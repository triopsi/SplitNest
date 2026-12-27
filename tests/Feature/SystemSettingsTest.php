<?php

namespace Tests\Feature;

use App\Filament\Pages\SystemSettings;
use App\Models\Participant;
use App\Models\User;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Household preferences persist only through validated administrator requests. */
class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Toggle the Gravatar setting off and on via the settings page.
     *
     * Expects avatars to be hidden by default (no gravatar.com URLs anywhere)
     * and to appear for the user menu and participants once enabled.
     */
    public function test_gravatar_toggle_controls_avatars_everywhere(): void
    {
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();
        Participant::create(['name' => 'Max', 'email' => 'max@example.test']);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Gravatar is disabled by default: no avatars anywhere.
        $this->assertFalse(Settings::gravatarEnabled());
        $this->assertNull($admin->getFilamentAvatarUrl());
        $this->get('/admin?month=2027-01')->assertDontSee('gravatar.com/avatar/');

        // Enable via the settings page.
        Livewire::test(SystemSettings::class)
            ->assertSet('data.gravatar_enabled', false)
            ->set('data.gravatar_enabled', true)
            ->call('save');
        $this->assertTrue(Settings::gravatarEnabled());

        // User menu avatar and participant avatars appear.
        $this->assertSame('https://www.gravatar.com/avatar/'.md5($admin->email).'?s=80&d=initials', $admin->getFilamentAvatarUrl());
        $this->get('/admin?month=2027-01')->assertSee('gravatar.com/avatar/'.md5('max@example.test'), false);
    }

    /**
     * Change the Gravatar fallback style via the settings dropdown.
     *
     * Expects the chosen style to be persisted and used in generated avatar
     * URLs; the default stays 'initials'.
     */
    public function test_gravatar_style_dropdown_changes_the_avatar_fallback(): void
    {
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertSame('initials', Settings::gravatarStyle());
        Livewire::test(SystemSettings::class)
            ->assertSet('data.gravatar_style', 'initials')
            ->set('data.gravatar_enabled', true)
            ->set('data.gravatar_style', 'monsterid')
            ->call('save');
        $this->assertSame('monsterid', Settings::gravatarStyle());
        $this->assertStringContainsString('d=monsterid', (string) $admin->getFilamentAvatarUrl());
    }

    /** Revoke admin rights after the settings form was opened.
     * Expects HTTP 403 on save and no persisted preference changes.
     */
    public function test_revoked_administrator_cannot_save_an_already_open_settings_form(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Settings::set('dashboard_open_month', '1');
        $page = Livewire::test(SystemSettings::class)->set('data.dashboard_open_month', false);
        $before = DB::table('settings')->orderBy('key')->get()->map(fn (object $row): array => (array) $row)->all();
        $admin->update(['is_admin' => false]);

        $page->call('save')->assertForbidden();

        $this->assertSame($before, DB::table('settings')->orderBy('key')->get()->map(fn (object $row): array => (array) $row)->all());
    }

    /** Lose authentication after loading the settings form.
     * Expects HTTP 403 and an unchanged settings store instead of an anonymous write.
     */
    public function test_logged_out_user_cannot_save_an_already_open_settings_form(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(SystemSettings::class);
        Auth::logout();

        $page->call('save')->assertForbidden();

        $this->assertDatabaseCount('settings', 0);
    }

    /** Submit an invalid boolean alongside a valid mail change.
     * Expects form validation feedback and no partial writes to any settings key.
     */
    public function test_invalid_dashboard_preference_does_not_partially_save_other_settings(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(SystemSettings::class)->set('data.dashboard_open_month', 'invalid')
            ->set('data.mail_body', 'Changed mail body')->call('save')
            ->assertHasFormErrors(['dashboard_open_month']);

        $this->assertDatabaseCount('settings', 0);
    }
}
