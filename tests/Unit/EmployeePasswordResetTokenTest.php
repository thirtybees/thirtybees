<?php

namespace Tests\Unit;

use Codeception\Test\Unit;
use Customer;
use Employee;
use Tests\Support\UnitTester;

class EmployeePasswordResetTokenTest extends Unit
{
    /** @var UnitTester */
    protected UnitTester $tester;

    public function testEmployeeTokenIsValidOnlyForUnchangedEmployeeState()
    {
        $employee = $this->createEmployee();
        $token = $employee->getPasswordResetToken();

        $this->assertTrue($employee->isValidPasswordResetToken($token));

        $employee->passwd = '$2y$10$changedPasswordHash';
        $this->assertFalse($employee->isValidPasswordResetToken($token));
    }

    public function testEmployeeTokenIsInvalidatedByIdentityOrPrivilegeChanges()
    {
        $employee = $this->createEmployee();
        $token = $employee->getPasswordResetToken();

        $employee->email = 'changed@example.com';
        $this->assertFalse($employee->isValidPasswordResetToken($token));

        $employee = $this->createEmployee();
        $employee->id_profile = 2;
        $this->assertFalse($employee->isValidPasswordResetToken($token));

        $employee = $this->createEmployee();
        $employee->active = 0;
        $this->assertFalse($employee->isValidPasswordResetToken($token));

        $employee = $this->createEmployee();
        $employee->last_passwd_gen = '2026-12-11 12:01:00';
        $this->assertFalse($employee->isValidPasswordResetToken($token));
    }

    public function testCustomerAndEmployeeTokensCannotCrossIdentityDomains()
    {
        $employee = $this->createEmployee();
        $customer = (new \ReflectionClass(Customer::class))->newInstanceWithoutConstructor();
        $customer->id = $employee->id;
        $customer->email = $employee->email;
        $customer->passwd = $employee->passwd;
        $customer->last_passwd_gen = $employee->last_passwd_gen;

        $employeeToken = $employee->getPasswordResetToken(Employee::PASSWORD_RESET_TOKEN_VALIDITY);
        $customerToken = $customer->getPasswordResetToken(Employee::PASSWORD_RESET_TOKEN_VALIDITY);

        $this->assertTrue($employee->isValidPasswordResetToken($employeeToken));
        $this->assertTrue($customer->isValidPasswordResetToken($customerToken));
        $this->assertFalse($employee->isValidPasswordResetToken($customerToken));
        $this->assertFalse($customer->isValidPasswordResetToken($employeeToken));
    }

    public function testEmployeeTokenRejectsMalformedInput()
    {
        $employee = $this->createEmployee();

        $this->assertFalse($employee->isValidPasswordResetToken(''));
        $this->assertFalse($employee->isValidPasswordResetToken('123-invalid'));
        $this->assertFalse($employee->isValidPasswordResetToken(null));
    }

    public function testEmployeeTokenRejectsExpiredInput()
    {
        $employee = $this->createEmployee();
        $expires = time() - 1;
        $method = new \ReflectionMethod(Employee::class, 'computePasswordResetSignature');
        $method->setAccessible(true);
        $token = $expires.'-'.$method->invoke($employee, $expires);

        $this->assertFalse($employee->isValidPasswordResetToken($token));
    }

    /**
     * @return Employee
     */
    protected function createEmployee()
    {
        $employee = (new \ReflectionClass(Employee::class))->newInstanceWithoutConstructor();
        $employee->id = 42;
        $employee->id_profile = 1;
        $employee->active = 1;
        $employee->email = 'employee@example.com';
        $employee->passwd = '$2y$10$employeePasswordHash';
        $employee->last_passwd_gen = '2026-12-11 12:00:00';

        return $employee;
    }
}
