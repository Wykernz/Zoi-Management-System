<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationAndStaffManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_admin_staff_cannot_access_staff_management_routes(): void
    {
        $nonAdminEmails = [
            'orders@zoi.test',
            'kitchen@zoi.test',
            'fulfillment@zoi.test',
            'delivery@zoi.test',
        ];

        $target = User::where('email', 'kitchen@zoi.test')->firstOrFail();

        foreach ($nonAdminEmails as $email) {
            $user = User::where('email', $email)->firstOrFail();

            $this->actingAs($user)->get(route('staff.index'))->assertForbidden();
            $this->actingAs($user)->get(route('staff.create'))->assertForbidden();
            $this->actingAs($user)->post(route('staff.store'), [])->assertForbidden();
            $this->actingAs($user)->patch(route('staff.toggle-active', $target))->assertForbidden();
        }
    }

    public function test_admin_can_create_edit_and_deactivate_staff_members(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $kitchenRole = Role::where('slug', 'kitchen_staff')->firstOrFail();
        $fulfillmentRole = Role::where('slug', 'fulfillment_staff')->firstOrFail();

        // Create staff member with two roles
        $this->actingAs($admin)
            ->post(route('staff.store'), [
                'name' => 'Liza Mendoza',
                'email' => 'liza@zoi.test',
                'phone' => '09178889900',
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
                'roles' => [$kitchenRole->id, $fulfillmentRole->id],
            ])
            ->assertRedirect(route('staff.index'));

        $liza = User::with('roles')->where('email', 'liza@zoi.test')->firstOrFail();
        $this->assertTrue($liza->hasRole('kitchen_staff'));
        $this->assertTrue($liza->hasRole('fulfillment_staff'));
        $this->assertTrue($liza->is_active);

        // Update staff member
        $this->actingAs($admin)
            ->put(route('staff.update', $liza), [
                'name' => 'Liza M. Reyes',
                'email' => 'liza@zoi.test',
                'phone' => '09178889911',
                'roles' => [$fulfillmentRole->id],
            ])
            ->assertRedirect(route('staff.index'));

        $liza->refresh();
        $this->assertSame('Liza M. Reyes', $liza->name);
        $this->assertFalse($liza->hasRole('kitchen_staff'));
        $this->assertTrue($liza->hasRole('fulfillment_staff'));

        // Deactivate and reactivate staff member
        $this->actingAs($admin)
            ->patch(route('staff.toggle-active', $liza))
            ->assertSessionHas('success');

        $liza->refresh();
        $this->assertFalse($liza->is_active);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'staff.deactivated',
            'subject_id' => $liza->id,
        ]);
    }

    public function test_admin_cannot_deactivate_themselves_or_remove_own_admin_role(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $orderRole = Role::where('slug', 'order_staff')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('staff.toggle-active', $admin))
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('staff.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'phone' => $admin->phone,
                'roles' => [$orderRole->id],
            ])
            ->assertSessionHasErrors('roles');

        $admin->refresh();
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->isAdmin());
    }

    public function test_dashboard_renders_role_appropriate_information_for_each_role(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $kitchen = User::where('email', 'kitchen@zoi.test')->firstOrFail();
        $fulfillment = User::where('email', 'fulfillment@zoi.test')->firstOrFail();
        $delivery = User::where('email', 'delivery@zoi.test')->firstOrFail();

        // Admin sees financial sales and Staff & Roles link
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sales This Month')
            ->assertSee('Staff &amp; Roles', false);

        // Kitchen sees Kitchen Production Queue but NOT Sales This Month or Staff & Roles
        $this->actingAs($kitchen)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Kitchen Production Queue')
            ->assertDontSee('Sales This Month')
            ->assertDontSee('Staff &amp; Roles', false);

        // Fulfillment sees Awaiting Fulfillment QC but NOT Sales This Month
        $this->actingAs($fulfillment)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Awaiting Fulfillment QC')
            ->assertDontSee('Sales This Month');

        // Delivery sees Active Deliveries & Pickups but NOT Sales This Month
        $this->actingAs($delivery)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Active Deliveries &amp; Pickups', false)
            ->assertDontSee('Sales This Month');
    }

    public function test_model_policies_enforce_record_level_boundaries(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $deliveryStaff = User::where('email', 'delivery@zoi.test')->firstOrFail();

        $otherRider = User::factory()->create();
        $otherRider->roles()->attach(Role::where('slug', 'delivery_staff')->firstOrFail()->id);

        $inProgressOrder = Order::where('order_reference', 'ZOI-20261223-0001')->firstOrFail();
        $delivery = Delivery::where('order_id', $inProgressOrder->id)->firstOrFail();

        // Order staff cannot edit or cancel confirmed/in-progress orders; Admin can
        $this->assertFalse($orderStaff->can('update', $inProgressOrder));
        $this->assertFalse($orderStaff->can('cancel', $inProgressOrder));
        $this->assertTrue($admin->can('update', $inProgressOrder));
        $this->assertTrue($admin->can('cancel', $inProgressOrder));

        // Assigned delivery rider can update their delivery; another rider cannot (IDOR protection)
        $this->assertTrue($deliveryStaff->can('updateStatus', $delivery));
        $this->assertFalse($otherRider->can('updateStatus', $delivery));
    }
}
