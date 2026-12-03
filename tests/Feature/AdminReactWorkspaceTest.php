<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminReactWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_overview_and_react_directories_keep_super_admin_scope(): void
    {
        $company = Company::create(['name' => 'Fixture Company', 'is_active' => true, 'vat_number' => '000000012']);
        Company::create(['name' => 'Unmatched Example', 'is_active' => false]);
        $admin = User::factory()->create(['name' => 'Admin Fixture', 'is_super_admin' => true]);
        $member = User::factory()->create(['name' => 'Member Fixture', 'company_id' => $company->id, 'role' => 'member']);

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->actingAs($member)->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.companies.index'))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-invoiceai-admin', false)->assertSee('Επισκόπηση διαχείρισης')
            ->assertSee(route('admin.stripe.setup'));
        $this->get(route('admin.companies.index', ['search' => '000000012']))->assertOk()
            ->assertSee('Fixture Company')->assertDontSee('Unmatched Example')->assertSee('data-invoiceai-admin', false);
        $this->get(route('admin.users.index', ['company_id' => $company->id]))->assertOk()
            ->assertSee('Member Fixture')->assertSee(route('admin.users.impersonate', $member->id))
            ->assertDontSee(route('admin.users.impersonate', $admin->id))->assertDontSee($member->password);
    }
}
