<?php
namespace Tests\Feature\Security;
use Tests\TestCase;
use App\Models\User;
use App\Mail\OtpMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
class ExistingRegistrationTest extends TestCase
{
 use RefreshDatabase;
 private function input(): array{return ['name'=>'Owner','email'=>'existing@test.local','password'=>'old-password','password_confirmation'=>'old-password'];}
 public function test_verified_password_email_returns_specific_error_without_mutation_or_otp(): void {$this->existing(false);}
 public function test_verified_google_email_offers_google_without_mutation_or_otp(): void {$this->existing(true);}
 private function existing(bool $google): void {
  Mail::fake();config(['services.otp_enabled'=>true]);
  $u=User::create(['name'=>'Original','email'=>'existing@test.local','is_verified'=>1,'role'=>'user','password_hash'=>$google?null:Hash::make('original-password'),'google_id'=>$google?'google-test':null]);$before=$u->fresh()->getAttributes();
  $this->postJson('/api/auth/register',$this->input())->assertStatus(422)->assertJsonPath('code','email_already_registered')->assertJsonPath('sign_in_method',$google?'google':'password');
  $this->assertSame($before,$u->fresh()->getAttributes());Mail::assertNothingOutgoing();$this->assertDatabaseCount('personal_access_tokens',0);
 }
 public function test_same_pending_registration_can_retry_otp(): void {
  Mail::fake();config(['services.otp_enabled'=>true]);$u=User::create(['name'=>'Owner','email'=>'existing@test.local','is_verified'=>0,'role'=>'user','password_hash'=>Hash::make('old-password')]);
  $this->postJson('/api/auth/register',$this->input())->assertCreated()->assertJsonMissingPath('token');$this->assertDatabaseCount('users',1);$this->assertSame(0,(int)$u->fresh()->is_verified);Mail::assertQueued(OtpMail::class);
 }
}
