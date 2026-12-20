<?php

namespace Tests\Unit;

use Codeception\Test\Unit;
use Employee;

class AdminEmployeePasswordResetPermissionTest extends Unit
{
    protected function _after()
    {
        unset($_POST['passwd']);
    }

    public function testAjaxActionResolvesToResetHandler()
    {
        $method = 'ajaxProcess'.\Tools::toCamelCase('sendPasswordReset');

        $this->assertTrue(method_exists(\AdminEmployeesController::class, $method));
    }

    public function testEmployeesEditPermissionIsRequired()
    {
        $actor = $this->createEmployee(1, _PS_ADMIN_PROFILE_ + 1);
        $target = $this->createEmployee(2, _PS_ADMIN_PROFILE_ + 1);

        $this->assertFalse($this->createController($actor, false)->canReset($target));
        $this->assertTrue($this->createController($actor, true)->canReset($target));
    }

    public function testEmployeeCannotUseResetActionOnSelf()
    {
        $actor = $this->createEmployee(1, _PS_ADMIN_PROFILE_ + 1);

        $this->assertFalse($this->createController($actor, true)->canReset($actor));
    }

    public function testOnlySuperAdminCanResetAnotherSuperAdmin()
    {
        $regularActor = $this->createEmployee(1, _PS_ADMIN_PROFILE_ + 1);
        $superAdminActor = $this->createEmployee(2, _PS_ADMIN_PROFILE_);
        $superAdminTarget = $this->createEmployee(3, _PS_ADMIN_PROFILE_);

        $this->assertFalse($this->createController($regularActor, true)->canReset($superAdminTarget));
        $this->assertTrue($this->createController($superAdminActor, true)->canReset($superAdminTarget));
    }

    public function testInactiveEmployeeCannotReceiveResetLink()
    {
        $actor = $this->createEmployee(1, _PS_ADMIN_PROFILE_);
        $target = $this->createEmployee(2, _PS_ADMIN_PROFILE_ + 1, false);

        $this->assertFalse($this->createController($actor, true)->canReset($target));
    }

    public function testCreationDiscardsSubmittedPasswordAndGeneratesUnknownCredential()
    {
        $controller = $this->createController($this->createEmployee(1, _PS_ADMIN_PROFILE_), true);
        $_POST['passwd'] = 'AdministratorChosenPassword';

        $controller->prepareInvitationPassword();
        $firstPassword = $_POST['passwd'];
        $controller->prepareInvitationPassword();

        $this->assertNotSame('AdministratorChosenPassword', $firstPassword);
        $this->assertNotSame($firstPassword, $_POST['passwd']);
        $this->assertRegExp('/^[a-f0-9]{48}$/', $firstPassword);
        $this->assertTrue(\Validate::isPasswdAdmin($firstPassword));
    }

    /**
     * @param Employee $actor
     * @param bool $editAllowed
     *
     * @return TestableAdminEmployeesController
     */
    protected function createController(Employee $actor, $editAllowed)
    {
        $controller = (new \ReflectionClass(TestableAdminEmployeesController::class))->newInstanceWithoutConstructor();
        $controller->configure($actor, $editAllowed);

        return $controller;
    }

    /**
     * @param int $id
     * @param int $profileId
     * @param bool $active
     *
     * @return Employee
     */
    protected function createEmployee($id, $profileId, $active = true)
    {
        $employee = (new \ReflectionClass(Employee::class))->newInstanceWithoutConstructor();
        $employee->id = $id;
        $employee->id_profile = $profileId;
        $employee->active = $active ? 1 : 0;

        return $employee;
    }
}

class TestableAdminEmployeesController extends \AdminEmployeesController
{
    /** @var bool */
    protected $editAllowed = false;

    /**
     * @param Employee $actor
     * @param bool $editAllowed
     *
     * @return void
     */
    public function configure(Employee $actor, $editAllowed)
    {
        $this->context = (object) ['employee' => $actor];
        $this->editAllowed = (bool) $editAllowed;
    }

    /**
     * @return bool
     */
    protected function hasEditPermission()
    {
        return $this->editAllowed;
    }

    /**
     * @param Employee $employee
     *
     * @return bool
     */
    public function canReset(Employee $employee)
    {
        return $this->canResetEmployeePassword($employee);
    }

    /**
     * @return void
     */
    public function prepareInvitationPassword()
    {
        $this->prepareEmployeeInvitationPassword();
    }
}
