<?php

namespace Tests\Feature\Ads;

use App\Filament\Support\PreviewLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** The ads dashboard is a separate area: media buyers + owner only; media buyers never reach the content dashboard. */
class AdsAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_ads_sign_in_and_there_is_no_registration(): void
    {
        $this->get('/ads')->assertRedirect('/ads/login');
        $this->get('/ads/login')->assertOk();
        $this->get('/ads/register')->assertNotFound();
    }

    public function test_media_buyer_enters_ads_but_never_the_content_dashboard(): void
    {
        $this->importReference();
        $buyer = User::factory()->mediaBuyer()->create();
        $this->actingAs($buyer);

        $this->get('/ads')->assertOk();
        foreach (['/admin', '/admin/pages', '/admin/projects', '/admin/media', '/admin/contact-messages', '/admin/users', '/admin/settings/seo'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertFalse(Gate::allows('edit-content'));
        $this->assertFalse(Gate::allows('publish'));
        $this->assertTrue(Gate::allows('manage-ads'));
    }

    public function test_media_buyer_cannot_open_content_previews(): void
    {
        $this->importReference();
        $this->actingAs(User::factory()->mediaBuyer()->create());
        $url = PreviewLink::to('', 'en');
        $this->get($url)->assertForbidden();
    }

    public function test_editor_cannot_enter_the_ads_dashboard(): void
    {
        $this->actingAs($this->editor());
        $this->get('/ads')->assertForbidden();
        $this->assertFalse(Gate::allows('manage-ads'));
    }

    public function test_owner_enters_both_dashboards(): void
    {
        $this->importReference();
        $this->actingAs($this->owner());
        $this->get('/ads')->assertOk();
        $this->get('/admin')->assertOk();
    }

    public function test_inactive_media_buyer_is_locked_out(): void
    {
        $buyer = User::factory()->mediaBuyer()->create();
        $buyer->forceFill(['is_active' => false])->save();
        $this->actingAs($buyer)->get('/ads')->assertForbidden();
    }

    public function test_mass_assignment_cannot_grant_media_buyer_role(): void
    {
        $user = new User(['name' => 'x', 'email' => 'x@example.com', 'password' => 'secret-password-1', 'role' => 'media_buyer']);
        $this->assertSame('editor', $user->role->value);
    }
}
