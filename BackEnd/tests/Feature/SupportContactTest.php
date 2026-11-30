<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\User;
use App\Models\AppSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
class SupportContactTest extends TestCase
{
 use RefreshDatabase;
 protected function setUp(): void {parent::setUp();Sanctum::actingAs(User::create(['name'=>'Reader','email'=>'support-reader@test.local','role'=>'user','is_verified'=>1]),['*']);}
 public function test_no_configured_contact_returns_null(): void {$this->getJson('/api/user/support-contact')->assertOk()->assertJsonPath('contact',null);}
 public function test_only_configured_public_contact_fields_are_returned(): void {
  AppSetting::create(['key'=>'support_contact','version'=>1,'value'=>['email'=>' help@example.test ','phone'=>' +60123456789 ','internal_note'=>'not public']]);
  $this->getJson('/api/user/support-contact')->assertOk()->assertExactJson(['success'=>true,'contact'=>['email'=>'help@example.test','phone'=>'+60123456789']]);
 }
 public function test_empty_contact_is_hidden(): void {AppSetting::create(['key'=>'support_contact','version'=>1,'value'=>['email'=>' ','phone'=>'']]);$this->getJson('/api/user/support-contact')->assertOk()->assertJsonPath('contact',null);}
}
