<?php

namespace Tests\Feature;

use App\Models\CompactorBatch;
use App\Models\ComposterDeposit;
use App\Models\Location;
use App\Models\RvmMachine;
use App\Models\RecyclingSession;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PlatformPublicTest extends TestCase
{
    use RefreshDatabase;

    public function test_discovery_matrix(): void
    {
        config(['platform.enabled' => true]);
        $this->actingAsInventoryAdmin();
        RvmMachine::query()->update(['status' => 'inactive']);
        // Same station name, distinct identities; a pinless station must not borrow a machine pin.
        $first = Location::create(['name' => 'Shared name', 'spot' => 'Station lobby', 'latitude' => 3.54, 'longitude' => 103.43]);
        $second = Location::create(['name' => 'Shared name', 'spot' => null]);
        Location::create(['name' => 'Empty station']);
        $rvm = $this->machine('rvm', $first, 2, 'Old RVM name');
        $rvm->forceFill(['location_name' => 'Machine spot', 'latitude' => 1.25, 'longitude' => 101.25,
            'api_key_hash' => 'private-machine-secret', 'aluminum_level' => 20, 'plastic_level' => 85,
            'paper_level' => 10, 'fault_active' => true, 'last_seen_at' => now()])->save();
        $compactor = $this->machine('compactor', $first, 4, 'Different machine name');
        $composter = $this->machine('composter', $second, 1, 'Old RVM name');
        $composter->forceFill(['latitude' => 2.25, 'longitude' => 102.25])->save();
        $unassigned = $this->machine('rvm', $first, 3, 'Old RVM name');
        $unassigned->forceFill(['location_id' => null, 'location_name' => 'Legacy spot', 'latitude' => 4.5, 'longitude' => 104.5])->save();
        $last = $this->machine('rvm', $first, 5, 'Old RVM name');
        $last->forceFill(['location_id' => null, 'display_order' => null])->save();
        $this->machine('rvm', $first, 6)->update(['status' => 'inactive']);

        $response = $this->getJson('/api/platform/locations?schema=stations_v2')->assertOk()
            ->assertJsonPath('schema_version', 2)->assertJsonCount(4, 'stations');
        $stations = $response->json('stations');
        $this->assertSame(['location:'.$second->id, 'location:'.$first->id, 'unassigned:'.$unassigned->id, 'unassigned:'.$last->id], array_column($stations, 'id'));
        $this->assertSame(['Shared name', 'Shared name', 'Old RVM name', 'Old RVM name'], array_column($stations, 'name'));
        $this->assertSame(['id', 'name', 'spot', 'latitude', 'longitude', 'machines'], array_keys($stations[0]));
        $this->assertNull($stations[0]['spot']);
        $this->assertNull($stations[0]['latitude']);
        $this->assertNull($stations[0]['longitude']);
        $this->assertSame('Station lobby', $stations[1]['spot']);
        $this->assertSame(3.54, $stations[1]['latitude']);
        $this->assertSame(103.43, $stations[1]['longitude']);
        $this->assertSame([$rvm->id, $compactor->id], array_column($stations[1]['machines'], 'id'));
        $this->assertSame('Legacy spot', $stations[2]['spot']);
        $this->assertNull($stations[2]['latitude']);
        $this->assertNull($stations[2]['longitude']);
        $this->assertSame([$composter->id], array_column($stations[0]['machines'], 'id'));
        $row = $stations[1]['machines'][0];
        $this->assertEqualsCanonicalizing(['id', 'machine_code', 'name', 'location_name', 'machine_type', 'status',
            'fill_level', 'bins', 'is_demo', 'last_seen_at', 'fault_active'], array_keys($row));
        $this->assertSame('Machine spot', $row['location_name']);
        $this->assertSame('fault', $row['status']);
        $this->assertSame(85, $row['fill_level']);
        $this->assertSame(['aluminum' => 20, 'plastic' => 85, 'paper' => 10], $row['bins']);
        $this->assertFalse($row['is_demo']);
        $this->assertTrue($row['fault_active']);
        $this->assertSame($rvm->last_seen_at->toJSON(), $row['last_seen_at']);
        $response->assertJsonMissingPath('stations.0.machines.0.bins');
        $this->assertStringNotContainsString('private-machine-secret', $response->getContent());
        $this->assertStringNotContainsString('api_key_hash', $response->getContent());
        $this->assertNoItemKeys($response->json());

        // A rename changes labels only, never canonical identity or order.
        $first->update(['name' => 'Renamed station']);
        $renamed = $this->getJson('/api/platform/locations?schema=stations_v2')->assertOk()->json('stations');
        $this->assertSame(array_column($stations, 'id'), array_column($renamed, 'id'));
        $this->assertSame('Renamed station', $renamed[1]['name']);
    }

    public function test_old_client_new_server_discovery_contract(): void
    {
        config(['platform.enabled' => true]);
        RvmMachine::query()->update(['status' => 'inactive']);
        $lobby = Location::create(['name' => 'Lobby', 'spot' => 'New station metadata', 'latitude' => 3.54, 'longitude' => 103.43]);
        $library = Location::create(['name' => 'Library', 'latitude' => 4.54, 'longitude' => 104.43]);
        $a = $this->machine('rvm', $lobby, 2, 'Legacy A');
        $a->forceFill(['latitude' => 1.25, 'longitude' => 101.25, 'api_key_hash' => 'private-machine-secret'])->save();
        $b = $this->machine('rvm', $library, 1, 'Legacy B');
        $c = $this->machine('rvm', $library, 3, 'Legacy A');
        $d = $this->machine('rvm', $lobby, 4, 'Legacy A');
        $unassigned = $this->machine('rvm', $lobby, 5, 'Legacy A');
        $unassigned->update(['location_id' => null]);
        // Frozen v1 fields: neither new location_name nor station fields may leak into this contract.
        $row = fn ($m) => ['id' => $m->id, 'machine_code' => $m->machine_code, 'name' => $m->name,
            'machine_type' => 'rvm', 'status' => 'available', 'fill_level' => 0, 'is_demo' => false,
            'last_seen_at' => null, 'fault_active' => false, 'bins' => ['aluminum' => 0, 'plastic' => 0, 'paper' => 0]];
        $expected = ['success' => true, 'stations' => [
            ['id' => 'Legacy B', 'name' => 'Legacy B', 'places' => [
                ['id' => $library->id.':Legacy B', 'location' => 'Library', 'latitude' => 4.54, 'longitude' => 104.43, 'machines' => [$row($b)]],
            ]],
            ['id' => 'Legacy A', 'name' => 'Legacy A', 'places' => [
                ['id' => $lobby->id.':Legacy A', 'location' => 'Lobby', 'latitude' => 1.25, 'longitude' => 101.25, 'machines' => [$row($a), $row($d)]],
                ['id' => $library->id.':Legacy A', 'location' => 'Library', 'latitude' => 4.54, 'longitude' => 104.43, 'machines' => [$row($c)]],
            ]],
        ]];
        $this->getJson('/api/platform/locations')->assertOk()->assertExactJson($expected);
        $this->getJson('/api/platform/locations?schema=stations_v2')->assertOk()->assertJsonPath('schema_version', 2);
        $this->getJson('/api/platform/locations')->assertOk()->assertExactJson($expected);
    }

    public function test_discovery_schema_validation(): void
    {
        config(['platform.enabled' => true]);
        foreach (['stations_v1', 'stations_v3', '', 'stations_v2[]', ['stations_v2']] as $schema) {
            $this->getJson('/api/platform/locations?'.http_build_query(['schema' => $schema]))
                ->assertUnprocessable()->assertJsonValidationErrors('schema');
        }
        $this->getJson('/api/platform/locations')->assertOk()->assertJsonMissingPath('schema_version');
        $this->getJson('/api/platform/locations?schema=stations_v2')->assertOk()->assertJsonPath('schema_version', 2);
    }

    public function test_discovery_schema_error_is_translated(): void
    {
        config(['platform.enabled' => true]);
        foreach (['en', 'my', 'id'] as $locale) {
            $this->assertTrue(app('translator')->has('messages.discovery_schema_invalid', $locale, false));
            $this->withHeader('X-App-Locale', $locale)->getJson('/api/platform/locations?schema=unsupported')
                ->assertUnprocessable()->assertJsonPath('errors.schema.0', __('messages.discovery_schema_invalid', [], $locale));
        }
    }

    public function test_locations_group_active_machines_in_display_order_without_item_counts(): void
    {
        config(['platform.enabled' => true]);
        RvmMachine::query()->update(['status' => 'inactive']);
        $hub = Location::create(['name' => 'Pekan Hub', 'latitude' => 3.54, 'longitude' => 103.43]);
        $campus = Location::create(['name' => 'Campus']);
        Location::create(['name' => 'Empty']);

        $compactor = $this->machine('compactor', $hub, 2, 'Pekan Station');
        $rvm = $this->machine('rvm', $hub, 3, 'Pekan Station');
        $this->machine('composter', $hub, 4, 'Pekan Station');
        $this->machine('rvm', $campus, 1, 'Campus RVM');

        // This mixed inventory is now visible only to an admin; ordinary
        // public discovery excludes the simulated platform machines.
        $this->actingAsInventoryAdmin();

        // One card per station name; each place (location) of that name inside it.
        $response = $this->getJson('/api/platform/locations')->assertOk()
            ->assertJsonCount(2, 'stations')
            ->assertJsonPath('stations.0.name', 'Campus RVM')
            ->assertJsonPath('stations.0.places.0.location', 'Campus')
            ->assertJsonPath('stations.1.name', 'Pekan Station')
            ->assertJsonCount(1, 'stations.1.places')
            ->assertJsonPath('stations.1.places.0.location', 'Pekan Hub')
            ->assertJsonPath('stations.1.places.0.latitude', 3.54)
            ->assertJsonCount(3, 'stations.1.places.0.machines')
            ->assertJsonPath('stations.1.places.0.machines.0.id', $compactor->id)
            ->assertJsonPath('stations.1.places.0.machines.0.is_demo', true)
            ->assertJsonMissingPath('stations.1.places.0.machines.0.bins')
            ->assertJsonPath('stations.1.places.0.machines.1.id', $rvm->id)
            ->assertJsonPath('stations.1.places.0.machines.1.bins.plastic', 0);
        $this->assertNoItemKeys($response->json());
    }

    public function test_stats_show_carbon_by_machine_without_item_counts(): void
    {
        config(['platform.enabled' => true]);
        $location = Location::create(['name' => 'Test location']);
        $compactor = $this->machine('compactor', $location, 1);
        $composter = $this->machine('composter', $location, 2);
        $rvm = $this->machine('rvm', $location, 3);

        $user = User::create(['name' => 'Public Stats User', 'email' => 'platform-stats@example.test']);
        $session = RecyclingSession::create([
            'session_code' => 'PLATFORM-PUBLIC', 'user_id' => $user->id, 'machine_id' => $rvm->id, 'status' => 'completed',
        ]);
        Transaction::create([
            'session_id' => $session->id, 'user_id' => $user->id, 'machine_id' => $rvm->id,
            'material_selected' => 'aluminum', 'is_valid' => true,
        ]);
        CompactorBatch::create([
            'machine_id' => $compactor->id, 'plastic_count' => 15, 'aluminum_count' => 10,
            'points_earned' => 400, 'carbon_kg' => 2.44,
        ]);
        ComposterDeposit::create(['machine_id' => $composter->id, 'weight_kg' => 5, 'points_earned' => 50, 'carbon_kg' => 2.2]);
        ComposterDeposit::create([
            'machine_id' => $composter->id, 'weight_kg' => 2.5, 'points_earned' => 25, 'carbon_kg' => 1.1,
            'created_at' => now()->startOfMonth()->subDay(),
        ]);

        $response = $this->getJson('/api/platform/stats')->assertOk()
            ->assertJsonPath('stats.machines.compactor', 0)
            ->assertJsonPath('stats.machines.composter', 0)
            ->assertJsonPath('stats.carbon_saved_kg', 0.226)
            ->assertJsonPath('stats.month.carbon_saved_kg', 0.226)
            ->assertJsonPath('stats.month.carbon_by_machine_kg.rvm', 0.226)
            ->assertJsonPath('stats.month.carbon_by_machine_kg.compactor', 0)
            ->assertJsonPath('stats.month.carbon_by_machine_kg.composter', 0);
        $this->assertNoItemKeys($response->json());
    }

    public function test_both_endpoints_return_404_when_disabled(): void
    {
        config(['platform.enabled' => false]);

        $this->getJson('/api/platform/stats')->assertNotFound();
        $this->getJson('/api/platform/locations')->assertNotFound();
    }

    public function test_old_public_stats_do_not_change_when_enabled(): void
    {
        config(['platform.enabled' => false]);
        Cache::forget('rvm:public_stats');
        $before = $this->getJson('/api/stats/public')->assertOk()->json();

        config(['platform.enabled' => true]);
        $location = Location::create(['name' => 'Test']);
        $this->machine('compactor', $location, 1);
        Cache::forget('rvm:public_stats');
        $this->getJson('/api/stats/public')->assertOk()->assertExactJson($before);
    }

    public function test_two_stations_at_one_location_get_two_cards(): void
    {
        config(['platform.enabled' => true]);
        $this->actingAsInventoryAdmin();
        RvmMachine::query()->update(['status' => 'inactive']);
        $lobby = Location::create(['name' => 'Main Lobby']);
        $this->machine('rvm', $lobby, 1, 'RVM UMPSA Gambang');
        $this->machine('compactor', $lobby, 2, 'RVM UMPSA Gambang');
        $this->machine('rvm', $lobby, 3, 'RVM Library');

        $this->getJson('/api/platform/locations')->assertOk()
            ->assertJsonCount(2, 'stations')
            ->assertJsonPath('stations.0.name', 'RVM UMPSA Gambang')
            ->assertJsonCount(2, 'stations.0.places.0.machines')
            ->assertJsonPath('stations.1.name', 'RVM Library')
            ->assertJsonPath('stations.1.places.0.location', 'Main Lobby');
    }

    public function test_one_name_at_several_places_is_one_card_with_its_places_in_order(): void
    {
        config(['platform.enabled' => true]);
        $this->actingAsInventoryAdmin();
        RvmMachine::query()->update(['status' => 'inactive']);
        $lobby = Location::create(['name' => 'Main Lobby']);
        $library = Location::create(['name' => 'Library']);
        $cafe = Location::create(['name' => 'Cafeteria']);
        $this->machine('rvm', $library, 2, 'RVM UMPSA Gambang');
        $this->machine('rvm', $lobby, 1, 'RVM UMPSA Gambang');
        $this->machine('rvm', $cafe, 3, 'RVM UMPSA Gambang');
        $this->machine('composter', $cafe, 4, 'RVM UMPSA Gambang');
        $this->machine('rvm', $lobby, 5, 'RVM UMPSA Pekan');

        $this->getJson('/api/platform/locations')->assertOk()
            ->assertJsonCount(2, 'stations')
            ->assertJsonPath('stations.0.name', 'RVM UMPSA Gambang')
            ->assertJsonCount(3, 'stations.0.places')
            ->assertJsonPath('stations.0.places.0.location', 'Main Lobby')
            ->assertJsonPath('stations.0.places.1.location', 'Library')
            ->assertJsonPath('stations.0.places.2.location', 'Cafeteria')
            ->assertJsonCount(2, 'stations.0.places.2.machines')
            ->assertJsonPath('stations.1.name', 'RVM UMPSA Pekan');
    }

    public function test_each_card_maps_its_own_machines_not_the_shared_location_name(): void
    {
        config(['platform.enabled' => true]);
        RvmMachine::query()->update(['status' => 'inactive']);
        // "Main Lobby" exists on both campuses; the Location row only keeps the first coordinates.
        $lobby = Location::create(['name' => 'Main Lobby', 'latitude' => 3.54, 'longitude' => 103.43]);
        $this->machine('rvm', $lobby, 1, 'RVM UMPSA Pekan')->update(['latitude' => 3.5397, 'longitude' => 103.4301]);
        $this->machine('rvm', $lobby, 2, 'RVM UMPSA Gambang')->update(['latitude' => 3.7237, 'longitude' => 103.1233]);
        $this->machine('rvm', $lobby, 3, 'RVM No Coordinates');

        $this->getJson('/api/platform/locations')->assertOk()
            ->assertJsonPath('stations.0.places.0.latitude', 3.5397)
            ->assertJsonPath('stations.1.places.0.latitude', 3.7237)
            ->assertJsonPath('stations.1.places.0.longitude', 103.1233)
            // No machine coordinates: fall back to the location's own.
            ->assertJsonPath('stations.2.places.0.latitude', 3.54);
    }

    private function actingAsInventoryAdmin(): void
    {
        // Plan v6 Task 5a: only admins see the mixed real/demo inventory.
        \Laravel\Sanctum\Sanctum::actingAs(User::create(['name' => 'Inventory admin',
            'email' => 'inventory@test.local', 'role' => 'admin', 'is_verified' => true]));
    }

    private function machine(string $type, Location $location, int $order, ?string $name = null): RvmMachine
    {
        return RvmMachine::forceCreate([
            'machine_code' => 'PUBLIC-' . $order, 'name' => $name ?? $type, 'location_id' => $location->id,
            'machine_type' => $type, 'display_order' => $order, 'is_demo' => $type !== 'rvm',
        ]);
    }

    private function assertNoItemKeys(array $json): void
    {
        foreach ($json as $key => $value) {
            $this->assertStringNotContainsString('items', (string) $key);
            if (is_array($value)) {
                $this->assertNoItemKeys($value);
            }
        }
    }
}
