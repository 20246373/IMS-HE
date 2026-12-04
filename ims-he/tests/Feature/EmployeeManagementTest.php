<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role): User
    {
        static $number = 0;
        $number++;

        return User::create([
            'email' => "employee-manager-{$number}@example.com",
            'password' => 'secret123',
            'role' => $role,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function employee(array $overrides = []): Employee
    {
        return Employee::create(array_merge([
            'first_name' => 'Ana',
            'last_name' => 'Santos',
            'position' => 'Clerk',
            'daily_rate' => 500,
            'date_hired' => '2025-01-15',
            'status' => 'Active',
        ], $overrides));
    }

    public function test_finance_manager_can_add_employee_and_audit_it(): void
    {
        $financeManager = $this->staff(User::FINANCE_MANAGER);

        $this->actingAs($financeManager)->get(route('employees.create'))->assertOk()
            ->assertSee('name="phone_number"', false)
            ->assertSee('name="emergency_contact_number"', false)
            ->assertSee('name="address"', false)
            ->assertSee('<label for="phone_number" class="required">Phone number</label>', false)
            ->assertSee('<label for="emergency_contact_number" class="required">Emergency contact number</label>', false)
            ->assertSee('<label class="required" for="address">Address</label>', false);

        $response = $this->actingAs($financeManager)->post(route('employees.store'), [
            'first_name' => 'Lina',
            'last_name' => 'Cruz',
            'email' => 'Lina.Cruz@Example.com',
            'position' => 'Cashier',
            'daily_rate' => '₱650.50',
            'sss_no' => '34-1234567-8',
            'philhealth_no' => '12-345678901-2',
            'pagibig_no' => '1210-1234-5678',
            'tin_no' => '123-456-789-000',
            'phone_number' => '+639171234567',
            'emergency_contact_number' => '09181234567',
            'address' => '12 Mabini Street, Manila',
            'date_hired' => '2025-02-01',
            'status' => 'Active',
        ]);

        $response->assertRedirect(route('employees.index'));
        $employee = Employee::where('first_name', 'Lina')->firstOrFail();
        $this->assertSame('650.50', number_format((float) $employee->daily_rate, 2, '.', ''));
        $this->assertSame('+639171234567', $employee->phone_number);
        $this->assertSame('09181234567', $employee->emergency_contact_number);
        $this->assertSame('12 Mabini Street, Manila', $employee->address);
        $this->actingAs($financeManager)->get(route('employees.show', $employee))->assertOk()
            ->assertSee('+639171234567')
            ->assertSee('09181234567')
            ->assertSee('12 Mabini Street, Manila');
        $account = User::where('email', 'lina.cruz@example.com')->firstOrFail();
        $this->assertSame($employee->employee_id, $account->employee_id);
        $this->assertSame(User::PENDING, $account->role);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'Created',
            'table_name' => 'employees',
            'record_id' => $employee->employee_id,
        ]);
    }

    public function test_index_searches_by_name_and_displays_linked_account_email_and_rate(): void
    {
        $employee =         $this->employee([
            'phone_number' => '09171234567',
            'emergency_contact_number' => '+639181234567',
            'address' => '12 Mabini Street',
        ]);
        User::create([
            'employee_id' => $employee->employee_id,
            'email' => 'ana@example.com',
            'password' => 'secret123',
            'role' => User::EMPLOYEE,
            'status' => User::STATUS_ACTIVE,
        ]);
        $this->employee(['first_name' => 'Ben', 'last_name' => 'Reyes']);

        $this->actingAs($this->staff(User::FINANCE_MANAGER))
            ->get(route('employees.index', ['q' => 'Ana']))
            ->assertOk()
            ->assertSee('Ana Santos')
            ->assertSee('ana@example.com')
            ->assertSee('₱500.00')
            ->assertSee('09171234567')
            ->assertSee('+639181234567')
            ->assertSee('12 Mabini Street')
            ->assertDontSee('Ben Reyes');
    }

    public function test_finance_manager_can_edit_employee_but_read_only_fields_are_ignored(): void
    {
        $financeManager = $this->staff(User::FINANCE_MANAGER);
        $employee = $this->employee();

        $this->actingAs($financeManager)->put(route('employees.update', $employee), [
            'first_name' => 'Tampered',
            'last_name' => 'Name',
            'date_hired' => '2030-01-01',
            'position' => 'Supervisor',
            'email' => 'ana.santos@example.com',
            'daily_rate' => '700.25',
            'sss_no' => '123',
            'philhealth_no' => '456',
            'pagibig_no' => '789',
            'tin_no' => '000',
            'phone_number' => '09171234567',
            'emergency_contact_number' => '+639187654321',
            'address' => 'Unit 4, 25 Rizal Avenue',
            'status' => 'Active',
        ])->assertRedirect(route('employees.index'));

        $updated = $employee->fresh();
        $this->assertSame('Ana', $updated->first_name);
        $this->assertSame('Santos', $updated->last_name);
        $this->assertSame('2025-01-15', $updated->date_hired);
        $this->assertSame('Supervisor', $updated->position);
        $this->assertSame('123', $updated->sss_no);
        $this->assertSame('09171234567', $updated->phone_number);
        $this->assertSame('+639187654321', $updated->emergency_contact_number);
        $this->assertSame('Unit 4, 25 Rizal Avenue', $updated->address);
        $this->assertSame('ana.santos@example.com', $updated->user->email);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'Updated',
            'table_name' => 'employees',
            'record_id' => $employee->employee_id,
        ]);
    }

    public function test_edit_page_shows_the_fixed_name_and_hire_date(): void
    {
        $employee = $this->employee([
            'phone_number' => '09171234567',
            'emergency_contact_number' => '09181234567',
            'address' => '24 Main Street',
        ]);

        $this->actingAs($this->staff(User::FINANCE_MANAGER))->get(route('employees.edit', $employee))->assertOk()
            ->assertSee('value="Ana"', false)
            ->assertSee('value="Santos"', false)
            ->assertSee('value="Jan 15, 2025"', false)
            ->assertSee('value="09171234567"', false)
            ->assertSee('value="09181234567"', false)
            ->assertSee('24 Main Street');
    }

    public function test_legacy_contacts_remain_nullable_but_edits_require_valid_contact_details(): void
    {
        $employee = $this->employee();
        $president = $this->staff(User::PRESIDENT);

        $this->actingAs($president)->get(route('employees.show', $employee))->assertOk()
            ->assertSee('Phone number')
            ->assertSee('Emergency contact number')
            ->assertSee('Address')
            ->assertSee('—');

        $this->actingAs($this->staff(User::FINANCE_MANAGER))->get(route('employees.edit', $employee))->assertOk()
            ->assertSee('<label for="phone_number" class="required">Phone number</label>', false)
            ->assertSee('<label for="emergency_contact_number" class="required">Emergency contact number</label>', false)
            ->assertSee('<label class="required" for="address">Address</label>', false);

        $this->actingAs($this->staff(User::FINANCE_MANAGER))->put(route('employees.update', $employee), [
            'email' => 'ana.santos@example.com',
            'position' => 'Clerk',
            'daily_rate' => 500,
            'sss_no' => '123',
            'philhealth_no' => '456',
            'pagibig_no' => '789',
            'tin_no' => '000',
            'status' => 'Active',
        ])->assertSessionHasErrors(['phone_number', 'emergency_contact_number', 'address']);

        $this->actingAs($this->staff(User::FINANCE_MANAGER))->put(route('employees.update', $employee), [
            'email' => 'ana.santos@example.com',
            'position' => 'Clerk',
            'daily_rate' => 500,
            'sss_no' => '123',
            'philhealth_no' => '456',
            'pagibig_no' => '789',
            'tin_no' => '000',
            'phone_number' => '0917123456',
            'emergency_contact_number' => '+6391812345678',
            'address' => str_repeat('a', 256),
            'status' => 'Active',
        ])->assertSessionHasErrors(['phone_number', 'emergency_contact_number', 'address']);

        $this->assertNull($employee->fresh()->phone_number);
        $this->assertNull($employee->fresh()->emergency_contact_number);
        $this->assertNull($employee->fresh()->address);
    }

    public function test_employee_can_view_own_profile_and_unlinked_accounts_are_redirected(): void
    {
        $employee = $this->employee([
            'phone_number' => '09171234567',
            'emergency_contact_number' => '+639181234567',
            'address' => '24 Main Street',
        ]);
        $account = $this->staff(User::EMPLOYEE);
        $account->update(['employee_id' => $employee->employee_id]);

        $this->actingAs($account)->get(route('employee.profile'))->assertOk()
            ->assertSee('My Profile')
            ->assertSee('09171234567')
            ->assertSee('+639181234567')
            ->assertSee('24 Main Street');

        $this->actingAs($this->staff(User::EMPLOYEE))->get(route('employee.profile'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('warning');
    }

    public function test_employee_can_update_own_contact_details_but_not_pay_fields(): void
    {
        $employee = $this->employee();
        $account = $this->staff(User::EMPLOYEE);
        $account->update(['employee_id' => $employee->employee_id]);

        $this->actingAs($account)->patch(route('employee.profile.update'), [
            'phone_number' => '09171234567',
            'emergency_contact_number' => '+639181234567',
            'address' => '24 Main Street',
            'daily_rate' => 9999,
            'position' => 'Owner',
        ])->assertRedirect(route('employee.profile'));

        $fresh = $employee->fresh();
        $this->assertSame('09171234567', $fresh->phone_number);
        $this->assertSame('24 Main Street', $fresh->address);
        $this->assertNotEquals(9999, $fresh->daily_rate);
        $this->assertNotSame('Owner', $fresh->position);
    }

    public function test_resigning_employee_updates_status_and_audits_it(): void
    {
        $financeManager = $this->staff(User::FINANCE_MANAGER);
        $employee = $this->employee();

        $this->actingAs($financeManager)->post(route('employees.resign', $employee))
            ->assertRedirect(route('employees.index'));

        $this->assertSame('Resigned', $employee->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'Resigned',
            'table_name' => 'employees',
            'record_id' => $employee->employee_id,
        ]);
    }

    public function test_employee_validation_rejects_missing_fields_and_future_hire_date(): void
    {
        $financeManager = $this->staff(User::FINANCE_MANAGER);

        $this->actingAs($financeManager)->post(route('employees.store'), [
            'first_name' => '',
            'last_name' => '',
            'position' => '',
            'daily_rate' => 'not money',
            'date_hired' => now()->addDay()->toDateString(),
            'status' => 'Unknown',
        ])->assertSessionHasErrors([
            'first_name',
            'email',
            'sss_no',
            'philhealth_no',
            'pagibig_no',
            'tin_no',
            'last_name',
            'position',
            'daily_rate',
            'date_hired',
            'status',
            'phone_number',
            'emergency_contact_number',
            'address',
        ]);

        $this->assertDatabaseCount('employees', 0);
    }

    public function test_president_can_view_employees_but_cannot_open_write_forms_or_change_records(): void
    {
        $president = $this->staff(User::PRESIDENT);
        $employee = $this->employee();

        $this->actingAs($president)->get(route('employees.index'))->assertOk()
            ->assertSee(route('employees.show', $employee), false)
            ->assertDontSee(route('employees.create'), false)
            ->assertDontSee(route('employees.edit', $employee), false)
            ->assertDontSee('Resign');

        $this->actingAs($president)->get(route('employees.create'))->assertForbidden();
        $this->actingAs($president)->get(route('employees.edit', $employee))->assertForbidden();
        $this->actingAs($president)->post(route('employees.store'), [])->assertForbidden();
        $this->actingAs($president)->put(route('employees.update', $employee), [])->assertForbidden();
        $this->actingAs($president)->post(route('employees.resign', $employee))->assertForbidden();

        $this->assertSame('Active', $employee->fresh()->status);
        $this->post('/logout')->assertRedirect(route('staff.login'));
        $this->assertGuest('web');
    }

    public function test_only_president_and_finance_manager_can_manage_employees(): void
    {
        $employee = $this->employee();

        foreach ([User::EMPLOYEE, User::STORE_SUPERVISOR, User::ADMINISTRATOR] as $role) {
            $this->actingAs($this->staff($role))
                ->get(route('employees.index'))
                ->assertForbidden();
        }

        $this->assertSame('Active', $employee->fresh()->status);
    }
}
