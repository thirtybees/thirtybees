<?php
/**
 * 2007-2016 PrestaShop
 *
 * thirty bees is an extension to the PrestaShop e-commerce software developed by PrestaShop SA
 * Copyright (C) 2017-2024 thirty bees
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@thirtybees.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to https://www.thirtybees.com for more information.
 *
 * @author    thirty bees <contact@thirtybees.com>
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright 2017-2024 thirty bees
 * @copyright 2007-2016 PrestaShop SA
 * @license   http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 *  PrestaShop is an internationally registered trademark & property of PrestaShop SA
 */

use Thirtybees\Core\DependencyInjection\ServiceLocator;

/**
 * Class AdminEmployeesControllerCore
 *
 * @property Employee|null $object
 */
class AdminEmployeesControllerCore extends AdminController
{
    /** @var array profiles list */
    protected $profiles_array = [];

    /** @var array themes list */
    protected $themes = [];

    /** @var array tabs list */
    protected $tabs_list = [];

    /** @var bool $restrict_edition */
    protected $restrict_edition = false;

    /**
     * AdminEmployeesControllerCore constructor.
     *
     * @throws PrestaShopException
     */
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'employee';
        $this->className = 'Employee';
        $this->lang = false;
        $this->context = Context::getContext();

        $this->addRowAction('edit');
        $this->addRowAction('delete');
        $this->addRowActionSkipList('delete', [(int) $this->context->employee->id]);

        $this->bulk_actions = [
            'delete' => [
                'text'    => $this->l('Delete selected'),
                'confirm' => $this->l('Delete selected items?'),
                'icon'    => 'icon-trash',
            ],
        ];
        /*
        check if there are more than one superAdmin
        if it's the case then we can delete a superAdmin
        */
        $superAdmin = Employee::countProfile(_PS_ADMIN_PROFILE_, true);
        if ($superAdmin == 1) {
            $superAdminArray = Employee::getEmployeesByProfile(_PS_ADMIN_PROFILE_, true);
            $superAdminId = [];
            foreach ($superAdminArray as $val) {
                $superAdminId[] = $val['id_employee'];
            }
            $this->addRowActionSkipList('delete', $superAdminId);
        }

        $profiles = Profile::getProfiles($this->context->language->id);
        if (!$profiles) {
            $this->errors[] = Tools::displayError('No profile.');
        } else {
            foreach ($profiles as $profile) {
                $this->profiles_array[$profile['name']] = $profile['name'];
            }
        }

        $this->fieldImageSettings = [
            [
                'name' => 'avatar',
                'dir'  => _PS_EMPLOYEE_IMG_DIR_,
                'width' => 150,
                'height' => 150,
            ],
        ];

        $this->fields_list = [
            'id_employee' => [
                'title' => $this->l('ID'),
                'align' => 'center',
                'class' => 'fixed-width-xs'
            ],
            'firstname'   => [
                'title' => $this->l('First Name')
            ],
            'lastname'    => [
                'title' => $this->l('Last Name')
            ],
            'email'       => [
                'title' => $this->l('Email address')
            ],
            'profile'     => [
                'title'      => $this->l('Profile'),
                'type' => 'select',
                'list' => $this->profiles_array,
                'filter_key' => 'pl!name',
                'class' => 'fixed-width-lg',
            ],
            'last_connection_date' => [
                'title' => $this->l('Last seen'),
                'align' => 'center',
            ],
            'active'      => [
                'title' => $this->l('Active'),
                'align' => 'center',
                'active' => 'status',
                'type'  => 'bool',
                'class' => 'fixed-width-sm',
            ],
        ];

        $this->fields_options = [
            'general' => [
                'title'  => $this->l('Employee options'),
                'fields' => [
                    'PS_PASSWD_TIME_BACK'            => [
                        'title'      => $this->l('Password regeneration'),
                        'hint'       => $this->l('Security: Minimum time to wait between two password changes.'),
                        'cast'       => 'intval',
                        'type'       => 'text',
                        'suffix'     => ' '.$this->l('minutes'),
                        'visibility' => Shop::CONTEXT_ALL,
                    ],
                    'PS_BO_ALLOW_EMPLOYEE_FORM_LANG' => [
                        'title'         => $this->l('Memorize the language used in Admin panel forms'),
                        'hint'          => $this->l('Allow employees to select a specific language for the Admin panel form.'),
                        'cast'          => 'intval',
                        'type'          => 'select',
                        'identifier'    => 'value',
                        'list'          => [
                            '0' => ['value' => 0, 'name' => $this->l('No')],
                            '1' => [
                                'value' => 1, 'name' => $this->l('Yes'),
                            ],
                        ], 'visibility' => Shop::CONTEXT_ALL,
                    ],
                ],
                'submit' => ['title' => $this->l('Save')],
            ],
        ];
        $rtl = $this->context->language->is_rtl ? '_rtl' : '';
        $path = _PS_ADMIN_DIR_.DIRECTORY_SEPARATOR.'themes'.DIRECTORY_SEPARATOR;
        foreach (scandir($path) as $theme) {
            if ($theme[0] != '.' && is_dir($path.$theme) && (@filemtime($path.$theme.DIRECTORY_SEPARATOR.'css'.DIRECTORY_SEPARATOR.'admin-theme.css'))) {
                if ($theme === 'default') {
                    // Use thirty bees style as default.
                    $cssFile = 'schemes'.$rtl.'/admin-theme-thirtybees'.$rtl.'.css';
                    if ( ! is_readable($path.$theme.'/css/'.$cssFile)) {
                        // Fall back to unstyled.
                        $cssFile = 'admin-theme'.$rtl.'.css';
                    }
                    $this->themes[] = [
                        'id'    => $theme.'|'.$cssFile,
                        'name'  => $this->l('Default'),
                    ];
                    // Add unstyled as a separate entity.
                    $this->themes[] = [
                        'id'    => $theme.'|admin-theme'.$rtl.'.css',
                        'name'  => 'Bootstrap',
                    ];
                } else {
                    $this->themes[] = [
                        'id'    => $theme.'|admin-theme'.$rtl.'.css',
                        'name'  => ucfirst($theme),
                    ];
                }

                // Add all available styles.
                if (is_readable($path.$theme.DIRECTORY_SEPARATOR.'css'.DIRECTORY_SEPARATOR.'schemes'.$rtl)) {
                    foreach (scandir($path.$theme.DIRECTORY_SEPARATOR.'css'.DIRECTORY_SEPARATOR.'schemes'.$rtl) as $css) {
                        if ($css[0] != '.' && preg_match('/\.css$/', $css)) {
                            $name = strpos($css, 'admin-theme-') !== false ? Tools::ucfirst(preg_replace('/^admin-theme-(.*)\.css$/', '$1', $css)) : $css;
                            $name = str_replace('_rtl', '', $name);
                            $this->themes[] = ['id' => $theme.'|schemes'.$rtl.'/'.$css, 'name' => $name];
                        }
                    }
                }
            }
        }

        $homeTab = Tab::getInstanceFromClassName('AdminDashboard', $this->context->language->id);
        $this->tabs_list[$homeTab->id] = [
            'name'     => $homeTab->name,
            'id_tab'   => $homeTab->id,
            'children' => [
                [
                    'id_tab' => $homeTab->id,
                    'name'   => $homeTab->name,
                ],
            ],
        ];
        foreach (Tab::getTabs($this->context->language->id, 0) as $tab) {
            if (Tab::checkTabRights($tab['id_tab'])) {
                $this->tabs_list[$tab['id_tab']] = $tab;
                foreach (Tab::getTabs($this->context->language->id, $tab['id_tab']) as $children) {
                    if (Tab::checkTabRights($children['id_tab'])) {
                        $this->tabs_list[$tab['id_tab']]['children'][] = $children;
                    }
                }
            }
        }
        parent::__construct();

        // An employee can edit its own profile
        if ($this->context->employee->id == Tools::getIntValue('id_employee')) {
            $this->restrict_edition = true;
            $this->tabAccess[Profile::PERMISSION_VIEW] = Profile::formatPermissionValue(true);
            $this->tabAccess[Profile::PERMISSION_EDIT] = Profile::formatPermissionValue(true);
        }
    }

    /**
     * @return void
     *
     * @throws PrestaShopException
     */
    public function setMedia()
    {
        parent::setMedia();
        $this->addJS(__PS_BASE_URI__.$this->admin_webpath.'/themes/'.$this->bo_theme.'/js/vendor/jquery-passy.js');
        $this->addjQueryPlugin('validate');
        $this->addJS(_PS_JS_DIR_.'jquery/plugins/validate/localization/messages_'.$this->context->language->iso_code.'.js');
    }

    /**
     * @return void
     *
     * @throws PrestaShopException
     */
    public function initPageHeaderToolbar()
    {
        parent::initPageHeaderToolbar();

        if (empty($this->display)) {
            $this->page_header_toolbar_btn['new_employee'] = [
                'href' => static::$currentIndex.'&addemployee&token='.$this->token,
                'desc' => $this->l('Add new employee', null, null, false),
                'icon' => 'process-icon-new',
            ];
        }

        if ($this->display == 'edit') {
            $obj = $this->loadObject(true);
            if (Validate::isLoadedObject($obj)) {
                /** @var Employee $obj */
                array_pop($this->toolbar_title);
                $this->toolbar_title[] = sprintf($this->l('Edit: %1$s %2$s'), $obj->lastname, $obj->firstname);
                $this->page_header_toolbar_title = implode(
                    ' '.Configuration::get('PS_NAVIGATION_PIPE').' ',
                    $this->toolbar_title
                );
            }
        }
    }

    /**
     * @return string
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public function renderList()
    {
        $this->_select = 'pl.`name` AS profile';
        $this->_join = 'LEFT JOIN `'._DB_PREFIX_.'profile` p ON a.`id_profile` = p.`id_profile`
		LEFT JOIN `'._DB_PREFIX_.'profile_lang` pl ON (pl.`id_profile` = p.`id_profile` AND pl.`id_lang` = '
            .(int) $this->context->language->id.')';
        $this->_use_found_rows = false;

        return parent::renderList();
    }

    /**
     * @return string
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public function renderForm()
    {
        /** @var Employee $obj */
        if (!($obj = $this->loadObject(true))) {
            return '';
        }

        $availableProfiles = Profile::getProfiles($this->context->language->id);

        if ($obj->id_profile == _PS_ADMIN_PROFILE_ && $this->context->employee->id_profile != _PS_ADMIN_PROFILE_) {
            $this->errors[] = Tools::displayError('You cannot edit the SuperAdmin profile.');

            return parent::renderForm();
        }

        $profiling = ServiceLocator::getInstance()->getProfiling();
        if (!$profiling->isEnabledGlobally()) {
            $profilingForm = [
                'legend' => [
                    'title' => $this->l('Profiling'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Profiling'),
                        'name' => 'employeeProfiling',
                        'required' => false,
                        'is_bool' => true,
                        'values' => [
                            [
                                'value' => 1,
                                'label' => $this->l('Yes'),
                            ],
                            [
                                'value' => 0,
                                'label' => $this->l('No'),
                            ],
                        ],
                        'hint' => $this->l('Temporarily enable performance profiling'),
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                ]
            ];
            $this->fields_value['employeeProfiling'] = $profiling->isEnabled();
        }

        $employeeForm = [
            'legend' => [
                'title' => $this->l('Employees'),
                'icon'  => 'icon-user',
            ],
            'input'  => [
                [
                    'type'     => 'text',
                    'class'    => 'fixed-width-xl',
                    'label'    => $this->l('First Name'),
                    'name'     => 'firstname',
                    'required' => true,
                ],
                [
                    'type'     => 'text',
                    'class'    => 'fixed-width-xl',
                    'label'    => $this->l('Last Name'),
                    'name'     => 'lastname',
                    'required' => true,
                ],
                [
                    'type'         => 'text',
                    'class'        => 'fixed-width-xxl',
                    'prefix'       => '<i class="icon-envelope-o"></i>',
                    'label'        => $this->l('Email address'),
                    'name'         => 'email',
                    'required'     => true,
                    'autocomplete' => false,
                ],
            ],
        ];

        if ($this->restrict_edition) {
            $employeeForm['input'][] = [
                'type'  => 'change-password',
                'label' => $this->l('Password'),
                'name'  => 'passwd',
            ];
        } elseif (!Validate::isLoadedObject($obj)) {
            $employeeForm['input'][] = [
                'type'         => 'html',
                'label'        => $this->l('Password'),
                'name'         => 'employee_password_invitation',
                'html_content' => '<p class="form-control-static">'.$this->l('The employee will choose their password using a secure link sent to their email address.').'</p>',
            ];
        } elseif ($this->canResetEmployeePassword($obj)) {
            $employeeForm['input'][] = [
                'type'         => 'html',
                'label'        => $this->l('Password'),
                'name'         => 'employee_password_reset',
                'html_content' => $this->renderEmployeePasswordResetButton($obj),
            ];
        }

        $image = _PS_EMPLOYEE_IMG_DIR_.$obj->id.'.'.$this->imageType;
        $imageUrl = ImageManager::thumbnail($image, $this->table.'_'.(int) $obj->id.'.'.$this->imageType, 150, $this->imageType, true, true);


        $employeeForm['input'] = array_merge(
            $employeeForm['input'], [
                [
                    'type'          => 'file',
                    'label'         => $this->l('Avatar'),
                    'name'          => 'avatar',
                    'display_image' => true,
                    'image'         => $imageUrl ?: false,
                    'delete_url'    => static::$currentIndex.'&'.$this->identifier.'='.$this->object->id.'&token='.$this->token.'&deleteImage=1',
                ],
                [
                    'type'     => 'switch',
                    'label'    => $this->l('Subscribe to thirty bees newsletter'),
                    'name'     => 'optin',
                    'required' => false,
                    'is_bool'  => true,
                    'values'   => [
                        [
                            'id'    => 'optin_on',
                            'value' => 1,
                            'label' => $this->l('Yes'),
                        ],
                        [
                            'id'    => 'optin_off',
                            'value' => 0,
                            'label' => $this->l('No'),
                        ],
                    ],
                    'hint'     => $this->l('thirty bees can provide you with guidance on a regular basis by sending you tips on how to optimize the management of your store which will help you grow your business. If you do not wish to receive these tips, you can disable this option.'),
                ],
                [
                    'type'    => 'default_tab',
                    'label'   => $this->l('Default page'),
                    'name'    => 'default_tab',
                    'hint'    => $this->l('This page will be displayed just after login.'),
                    'options' => $this->tabs_list,
                ],
                [
                    'type'    => 'select',
                    'label'   => $this->l('Language'),
                    'name'    => 'id_lang',
                    //'required' => true,
                    'options' => [
                        'query' => Language::getLanguages(false),
                        'id'    => 'id_lang',
                        'name'  => 'name',
                    ],
                ],
                [
                    'type'     => 'select',
                    'label'    => $this->l('Theme'),
                    'name'     => 'bo_theme_css',
                    'options'  => [
                        'query' => $this->themes,
                        'id'    => 'id',
                        'name'  => 'name',
                    ],
                    'onchange' => 'var value_array = $(this).val().split("|"); $("link").first().attr("href", "themes/" + value_array[0] + "/css/" + value_array[1]);',
                    'hint'     => $this->l('Back office theme.'),
                ],
                [
                    'type'     => 'radio',
                    'label'    => $this->l('Admin menu orientation'),
                    'name'     => 'bo_menu',
                    'required' => false,
                    'is_bool'  => true,
                    'values'   => [
                        [
                            'id'    => 'bo_menu_on',
                            'value' => 0,
                            'label' => $this->l('Top'),
                        ],
                        [
                            'id'    => 'bo_menu_off',
                            'value' => 1,
                            'label' => $this->l('Left'),
                        ],
                    ],
                ],
            ]
        );

        if ((int) $this->hasEditPermission() && !$this->restrict_edition) {
            $employeeForm['input'][] = [
                'type'     => 'switch',
                'label'    => $this->l('Active'),
                'name'     => 'active',
                'required' => false,
                'is_bool'  => true,
                'values'   => [
                    [
                        'id'    => 'active_on',
                        'value' => 1,
                        'label' => $this->l('Enabled'),
                    ],
                    [
                        'id'    => 'active_off',
                        'value' => 0,
                        'label' => $this->l('Disabled'),
                    ],
                ],
                'hint'     => $this->l('Allow or disallow this employee to log into the Admin panel.'),
            ];

            // if employee is not SuperAdmin (id_profile = 1), don't make it possible to select the admin profile
            if ($this->context->employee->id_profile != _PS_ADMIN_PROFILE_) {
                foreach ($availableProfiles as $i => $profile) {
                    if ($profile['id_profile'] == _PS_ADMIN_PROFILE_) {
                        unset($availableProfiles[$i]);
                        break;
                    }
                }
            }
            $employeeForm['input'][] = [
                'type'     => 'select',
                'label'    => $this->l('Permission profile'),
                'name'     => 'id_profile',
                'required' => true,
                'options'  => [
                    'query'   => $availableProfiles,
                    'id'      => 'id_profile',
                    'name'    => 'name',
                    'default' => [
                        'value' => '',
                        'label' => $this->l('-- Choose --'),
                    ],
                ],
            ];

            if (Shop::isFeatureActive()) {
                $this->context->smarty->assign('_PS_ADMIN_PROFILE_', (int) _PS_ADMIN_PROFILE_);
                $employeeForm['input'][] = [
                    'type'  => 'shop',
                    'label' => $this->l('Shop association'),
                    'hint'  => $this->l('Select the shops the employee is allowed to access.'),
                    'name'  => 'checkBoxShopAsso',
                ];
            }
        }

        $employeeForm['submit'] = [
            'title' => Validate::isLoadedObject($obj) ? $this->l('Save') : $this->l('Create employee'),
        ];

        $this->fields_form = [[ 'form' => $employeeForm ]];

        if (isset($profilingForm) && (int)$obj->id === Context::getContext()->employee->id) {
            $this->fields_form[] = ['form' => $profilingForm];
        }

        $this->multiple_fieldsets = true;

        $this->fields_value['passwd'] = false;
        $this->fields_value['bo_theme_css'] = $obj->bo_theme.'|'.$obj->bo_css;

        if (empty($obj->id)) {
            $this->fields_value['id_lang'] = $this->context->language->id;
            $this->context->smarty->assign([
                'employee_invitation_confirmation'          => true,
                'employee_invitation_confirmation_title'    => $this->l('Confirm employee creation'),
                'employee_invitation_email_label'            => $this->l('Invitation email:'),
                'employee_invitation_active_message'         => $this->l('The employee will choose their password using the secure link sent to this address. Create this employee?'),
                'employee_invitation_inactive_email_label'   => $this->l('Employee email:'),
                'employee_invitation_inactive_message'       => $this->l('This account is inactive, so no invitation will be sent. Create this employee?'),
            ]);
        }

        return parent::renderForm();
    }

    /**
     * Process delete
     *
     * @return bool|false|ObjectModel
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function processDelete()
    {
        if (!$this->canModifyEmployee()) {
            return false;
        }

        return parent::processDelete();
    }

    /**
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    protected function canModifyEmployee()
    {
        if ($this->restrict_edition) {
            $this->errors[] = Tools::displayError('You cannot disable or delete your own account.');

            return false;
        }

        $employee = new Employee(Tools::getIntValue('id_employee'));
        if ($employee->isLastAdmin()) {
            $this->errors[] = Tools::displayError('You cannot disable or delete the administrator account.');

            return false;
        }

        // It is not possible to delete an employee if he manages warehouses
        $warehouses = Warehouse::getWarehousesByEmployee(Tools::getIntValue('id_employee'));
        if (Tools::isSubmit('deleteemployee') && count($warehouses) > 0) {
            $this->errors[] = Tools::displayError('You cannot delete this account because it manages warehouses. Check your warehouses first.');

            return false;
        }

        return true;
    }

    /**
     * @return bool
     *
     * @throws PrestaShopException
     */
    public function processStatus()
    {
        if (!$this->canModifyEmployee()) {
            return false;
        }

        parent::processStatus();
    }

    /**
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function processSave()
    {
        $employee = new Employee(Tools::getIntValue('id_employee'));

        $submittedPassword = Tools::getValue('passwd', false);
        if (Validate::isLoadedObject($employee)
            && (int) $employee->id !== (int) $this->context->employee->id
            && $submittedPassword !== false
            && $submittedPassword !== ''
        ) {
            $this->errors[] = Tools::displayError('Passwords for other employees must be reset by email.');

            return false;
        }

        // If the employee is editing its own account
        if ($this->restrict_edition) {
            $currentPassword = trim(Tools::getValue('old_passwd'));
            if (Tools::getValue('passwd') && (empty($currentPassword) || !Validate::isPasswdAdmin($currentPassword) || !$employee->getByEmail($employee->email, $currentPassword))) {
                $this->errors[] = Tools::displayError('Your current password is invalid.');
            } elseif (Tools::getValue('passwd') && (!Tools::getValue('passwd2') || Tools::getValue('passwd') !== Tools::getValue('passwd2'))) {
                $this->errors[] = Tools::displayError('The confirmation password does not match.');
            }

            $_POST['id_profile'] = $_GET['id_profile'] = $employee->id_profile;
            $_POST['active'] = $_GET['active'] = $employee->active;

            // Unset set shops
            foreach ($_POST as $postkey => $postvalue) {
                if (strstr($postkey, 'checkBoxShopAsso_'.$this->table) !== false) {
                    unset($_POST[$postkey]);
                }
            }
            foreach ($_GET as $postkey => $postvalue) {
                if (strstr($postkey, 'checkBoxShopAsso_'.$this->table) !== false) {
                    unset($_GET[$postkey]);
                }
            }

            // Add current shops associated to the employee
            $result = Shop::getShopById((int) $employee->id, $this->identifier, $this->table);
            foreach ($result as $row) {
                $key = 'checkBoxShopAsso_'.$this->table;
                if (!isset($_POST[$key])) {
                    $_POST[$key] = [];
                }
                if (!isset($_GET[$key])) {
                    $_GET[$key] = [];
                }
                $_POST[$key][$row['id_shop']] = 1;
                $_GET[$key][$row['id_shop']] = 1;
            }
        }

        //if profile is super admin, manually fill checkBoxShopAsso_employee because in the form they are disabled.
        if ($_POST['id_profile'] == _PS_ADMIN_PROFILE_) {
            $result = Db::readOnly()->getArray(
                (new DbQuery())
                    ->select('`id_shop`')
                    ->from('shop')
            );
            foreach ($result as $row) {
                $key = 'checkBoxShopAsso_'.$this->table;
                if (!isset($_POST[$key])) {
                    $_POST[$key] = [];
                }
                if (!isset($_GET[$key])) {
                    $_GET[$key] = [];
                }
                $_POST[$key][$row['id_shop']] = 1;
                $_GET[$key][$row['id_shop']] = 1;
            }
        }

        if ($employee->isLastAdmin()) {
            if (Tools::getIntValue('id_profile') !== _PS_ADMIN_PROFILE_) {
                $this->errors[] = Tools::displayError('You should have at least one employee in the administrator group.');

                return false;
            }

            if (Tools::getvalue('active') == 0) {
                $this->errors[] = Tools::displayError('You cannot disable or delete the administrator account.');

                return false;
            }
        }

        if (Tools::getValue('bo_theme_css')) {
            $boTheme = explode('|', Tools::getValue('bo_theme_css'));
            $_POST['bo_theme'] = $boTheme[0];
            if (!in_array($boTheme[0], scandir(_PS_ADMIN_DIR_.DIRECTORY_SEPARATOR.'themes'))) {
                $this->errors[] = Tools::displayError('Invalid theme');

                return false;
            }
            if (isset($boTheme[1])) {
                $_POST['bo_css'] = $boTheme[1];
            }
        }

        if (Tools::isSubmit('employeeProfiling')) {
            $profiling = ServiceLocator::getInstance()->getProfiling();
            $profilingEnabled = Tools::getBoolValue('employeeProfiling');
            if ($profilingEnabled) {
                $profiling->enableForSession();
            } else {
                $profiling->disableForSession();
            }
        }

        $assos = $this->getSelectedAssoShop($this->table);
        if (!$assos && $this->table = 'employee') {
            if (Shop::isFeatureActive() && _PS_ADMIN_PROFILE_ != $_POST['id_profile']) {
                $this->errors[] = Tools::displayError('The employee must be associated with at least one shop.');
            }
        }

        if (count($this->errors)) {
            return false;
        }

        return parent::processSave();
    }

    /**
     * Object creation
     *
     * @return Employee|false
     * @throws PrestaShopException
     */
    public function processAdd()
    {
        // The back-office operator must never know or choose the initial
        // credential. Overwrite even a forged passwd field before validation.
        $this->prepareEmployeeInvitationPassword();

        /** @var Employee|false $object */
        $object = parent::processAdd();
        if (Validate::isLoadedObject($object)) {
            $object->getNotification()->initialize();

            if ($object->active) {
                $actorId = (int) $this->context->employee->id;
                Logger::addLog('Employee invitation link requested during back-office account creation.', 1, null, 'Employee', (int) $object->id, true, $actorId);
                $result = $this->sendEmployeePasswordSetupEmail($object, false);
                if ($result === 'sent') {
                    $this->confirmations[] = sprintf(
                        $this->l('A password setup link has been sent to %s.'),
                        Tools::safeOutput($object->email)
                    );
                } else {
                    Logger::addLog('Failed to send an employee invitation email.', 3, null, 'Employee', (int) $object->id, true, $actorId);
                    $this->warnings[] = $this->getEmployeePasswordEmailFailureMessage($result, true);
                }
            } else {
                $this->informations[] = $this->l('The employee was created without an invitation because the account is inactive. Activate it, then use the password reset button to send a setup link.');
            }
        }
        return $object;
    }

    /**
     * Generate an unknown internal credential for a newly-created employee.
     * The credential only satisfies the object invariant until the employee
     * chooses a password through the email ownership flow.
     *
     * @return string
     *
     * @throws Exception
     */
    protected function generateEmployeeInvitationPassword()
    {
        return bin2hex(random_bytes(24));
    }

    /**
     * Replace any submitted initial password with a server-generated secret.
     *
     * @return void
     *
     * @throws Exception
     */
    protected function prepareEmployeeInvitationPassword()
    {
        $_POST['passwd'] = $this->generateEmployeeInvitationPassword();
    }


    /**
     * @param string|bool $className
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function validateRules($className = false)
    {
        $employee = new Employee(Tools::getIntValue('id_employee'));

        if (!Validate::isLoadedObject($employee) && !Validate::isPasswd(Tools::getvalue('passwd'), Validate::ADMIN_PASSWORD_LENGTH)) {
            return !($this->errors[] = sprintf(
                Tools::displayError('The password must be at least %s characters long.'),
                Validate::ADMIN_PASSWORD_LENGTH
            ));
        }

        parent::validateRules($className);
    }

    /**
     * @return bool
     * @throws PrestaShopException
     */
    public function postProcess()
    {
        if ((Tools::isSubmit('submitBulkdeleteemployee') || Tools::isSubmit('submitBulkdisableSelectionemployee') || Tools::isSubmit('deleteemployee') || Tools::isSubmit('status') || Tools::isSubmit('statusemployee') || Tools::isSubmit('submitAddemployee')) && _PS_MODE_DEMO_) {
            $this->errors[] = Tools::displayError('This functionality has been disabled.');

            return false;
        }

        return parent::postProcess();
    }

    /**
     * Initialize content
     *
     * @return void
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public function initContent()
    {
        if ($this->context->employee->id == Tools::getIntValue('id_employee')) {
            $this->display = 'edit';
        }

        parent::initContent();
    }

    /**
     * @param int $idLang
     * @param string|null $orderBy
     * @param string|null $orderWay
     * @param int $start
     * @param int|null $limit
     * @param bool $idLangShop
     *
     * @throws PrestaShopException
     */
    public function getList(
        $idLang,
        $orderBy = null,
        $orderWay = null,
        $start = 0,
        $limit = null,
        $idLangShop = false
    ) {
        parent::getList($idLang, $orderBy, $orderWay, $start, $limit, $idLangShop);

        foreach ($this->_list as &$row) {
            $row['email'] = Tools::convertEmailFromIdn($row['email']);
        }
    }

    /**
     * Ajax process get tab by id profile
     *
     * @throws PrestaShopException
     */
    public function ajaxProcessGetTabByIdProfile()
    {
        $idProfile = Tools::getIntValue('id_profile');
        $tabs = Tab::getTabByIdProfile(0, $idProfile);
        $this->tabs_list = [];
        foreach ($tabs as $tab) {
            if (Tab::checkTabRights($tab['id_tab'])) {
                $this->tabs_list[$tab['id_tab']] = $tab;
                foreach (Tab::getTabByIdProfile($tab['id_tab'], $idProfile) as $children) {
                    if (Tab::checkTabRights($children['id_tab'])) {
                        $this->tabs_list[$tab['id_tab']]['children'][] = $children;
                    }
                }
            }
        }
        $this->ajaxDie(json_encode($this->tabs_list));
    }

    /**
     * Child validation
     *
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    protected function _childValidation()
    {
        if (!($obj = $this->loadObject(true))) {
            return false;
        }

        if (Tools::getIntValue('id_profile') === _PS_ADMIN_PROFILE_ && (int)$this->context->employee->id_profile !== _PS_ADMIN_PROFILE_) {
            $this->errors[] = Tools::displayError('The provided profile is invalid');
        }

        $email = $this->getFieldValue($obj, 'email');
        if (Validate::isEmail($email) && Employee::employeeExists($email) && (!Tools::getIntValue('id_employee')
                || ($employee = new Employee(Tools::getIntValue('id_employee'))) && $employee->email != $email)
        ) {
            $this->errors[] = Tools::displayError('An account already exists for this email address:').' '.$email;
        }
    }

    /**
     * Process bulk delete
     *
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    protected function processBulkDelete()
    {
        if (is_array($this->boxes) && !empty($this->boxes)) {
            foreach ($this->boxes as $idEmployee) {
                if ((int) $this->context->employee->id == (int) $idEmployee) {
                    $this->restrict_edition = true;

                    return $this->canModifyEmployee();
                }
            }
        }

        return parent::processBulkDelete();
    }

    /**
     * @param Employee $object
     *
     * @throws PrestaShopException
     */
    protected function afterUpdate($object)
    {
        parent::afterUpdate($object);

        // Update cookie if needed
        if (Tools::getIntValue('id_employee') == $this->context->employee->id && Tools::getValue('passwd')
            && $object->passwd != $this->context->employee->passwd
        ) {
            $this->context->cookie->passwd = $this->context->employee->passwd = $object->passwd;
        }
    }

    /**
     * Send an employee password reset link from the back office.
     *
     * @return void
     *
     * @throws PrestaShopException
     */
    protected function ajaxProcessSendPasswordReset()
    {
        $idEmployee = Tools::getIntValue('id_employee');
        $employee = new Employee($idEmployee);
        $actorId = (int) $this->context->employee->id;

        if (!Validate::isLoadedObject($employee) || !$this->canResetEmployeePassword($employee)) {
            Logger::addLog('Denied back-office employee password reset request.', 2, null, 'Employee', $idEmployee, true, $actorId);
            $this->ajaxDie(json_encode([
                'success' => 0,
                'text'    => $this->l('You do not have permission to reset this employee password.'),
            ]));
        }

        // Record every authorized click as an informational audit event. The
        // acting employee is stored separately by Logger and no token is logged.
        Logger::addLog('Employee password reset link requested from the back office.', 1, null, 'Employee', $idEmployee, true, $actorId);

        $result = $this->sendEmployeePasswordSetupEmail($employee, true);
        if ($result !== 'sent') {
            if ($result === 'prepare' || $result === 'mail') {
                Logger::addLog('Failed to send an employee password reset email.', 3, null, 'Employee', $idEmployee, true, $actorId);
            }
            $this->ajaxDie(json_encode([
                'success' => 0,
                'text'    => $this->getEmployeePasswordEmailFailureMessage($result),
            ]));
        }

        $this->ajaxDie(json_encode([
            'success' => 1,
            'text'    => $this->l('A password reset link has been sent to the employee.'),
        ]));
    }

    /**
     * Issue and send an employee password setup link.
     *
     * @param Employee $employee
     * @param bool $enforceCooldown
     *
     * @return string One of sent, inactive, shop, cooldown, prepare, or mail.
     *
     * @throws PrestaShopException
     */
    protected function sendEmployeePasswordSetupEmail(Employee $employee, $enforceCooldown)
    {
        if (!Validate::isLoadedObject($employee) || !$employee->active) {
            return 'inactive';
        }

        $associatedShops = $employee->getAssociatedShops();
        if (!$associatedShops && !$employee->isSuperAdmin()) {
            return 'shop';
        }

        $previousPasswordGenerationTime = $employee->last_passwd_gen;
        $nextEmailTime = strtotime($previousPasswordGenerationTime.'+'.Configuration::get('PS_PASSWD_TIME_BACK').' minutes');
        if ($enforceCooldown && $nextEmailTime >= time()) {
            return 'cooldown';
        }

        $employee->last_passwd_gen = date('Y-m-d H:i:s');
        $employee->setFieldsToUpdate(['last_passwd_gen' => true]);
        if (!$employee->update()) {
            return 'prepare';
        }

        $idShop = $associatedShops ? (int) min($associatedShops) : (int) $this->context->shop->id;
        $url = $this->context->link->getPageLink(
            'employee-password',
            true,
            (int) $employee->id_lang,
            http_build_query([
                'token'       => $employee->getPasswordResetToken(),
                'id_employee' => (int) $employee->id,
            ], '', '&'),
            false,
            $idShop
        );
        $params = [
            '{email}'     => $employee->email,
            '{lastname}'  => $employee->lastname,
            '{firstname}' => $employee->firstname,
            '{url}'       => $url,
            '{validity}'  => Employee::PASSWORD_RESET_TOKEN_VALIDITY,
        ];

        $sent = Mail::Send(
            $employee->id_lang,
            'employee_password',
            Mail::l('Set your employee account password', $employee->id_lang),
            $params,
            $employee->email,
            $employee->firstname.' '.$employee->lastname,
            null,
            null,
            null,
            null,
            _PS_MAIL_DIR_,
            false,
            $idShop
        );
        if (!$sent) {
            // Invalidate the unsent token and allow an immediate retry.
            $employee->last_passwd_gen = $previousPasswordGenerationTime;
            $employee->setFieldsToUpdate(['last_passwd_gen' => true]);
            $employee->update();

            return 'mail';
        }

        return 'sent';
    }

    /**
     * @param string $failure
     * @param bool $invitation
     *
     * @return string
     */
    protected function getEmployeePasswordEmailFailureMessage($failure, $invitation = false)
    {
        switch ($failure) {
            case 'inactive':
                return $this->l('The employee account must be active before a password setup link can be sent.');
            case 'shop':
                return $this->l('This employee is not associated with an active shop.');
            case 'cooldown':
                return sprintf($this->l('A password reset link was already requested within the last %s minutes.'), Configuration::get('PS_PASSWD_TIME_BACK'));
            case 'prepare':
                return $this->l('The password reset request could not be prepared.');
            default:
                return $invitation
                    ? $this->l('The employee was created, but the password setup email could not be sent. You can retry from the employee edit page.')
                    : $this->l('The password reset email could not be sent.');
        }
    }

    /**
     * @param Employee $employee
     *
     * @return bool
     */
    protected function canResetEmployeePassword(Employee $employee)
    {
        $actor = $this->context->employee;

        return $this->hasEditPermission()
            && Validate::isLoadedObject($actor)
            && Validate::isLoadedObject($employee)
            && $employee->active
            && (int) $actor->id !== (int) $employee->id
            && (!$employee->isSuperAdmin() || $actor->isSuperAdmin());
    }

    /**
     * @param Employee $employee
     *
     * @return string
     *
     * @throws PrestaShopException
     * @throws SmartyException
     */
    protected function renderEmployeePasswordResetButton(Employee $employee)
    {
        $template = $this->createTemplate('controllers/employees/password_reset.tpl');
        $template->assign([
            'employee_password_reset_url' => $this->context->link->getAdminLink('AdminEmployees'),
            'employee_password_reset_id'  => (int) $employee->id,
        ]);

        return $template->fetch();
    }

    /**
     * Ajax process form language
     *
     * @return void
     *
     * @throws PrestaShopException
     */
    protected function ajaxProcessFormLanguage()
    {
        $this->context->cookie->employee_form_lang = Tools::getIntValue('form_language_id');
        if (!$this->context->cookie->write()) {
            $this->ajaxDie('Error while updating cookie.');
        }
        $this->ajaxDie('Form language updated.');
    }

    /**
     * Ajax process toggle menu
     *
     * @return void
     *
     * @throws PrestaShopException
     */
    protected function ajaxProcessToggleMenu()
    {
        $this->context->cookie->collapse_menu = Tools::getIntValue('collapse');
        $this->context->cookie->write();
    }

    /**
     * @return void
     *
     * @throws PrestaShopException
     */
    protected function ajaxProcessDisableCampaign()
    {
        $this->setJSendErrorHandling();
        $employee = $this->context->employee;
        $employee->campaign_disabled = date('Y-m-d H:i:s');
        $employee->setFieldsToUpdate(['campaign_disabled']);
        $employee->update();
        if (Configuration::getSupporterInfo()) {
            $message = $this->l('The top bar and slider messages has been disabled');
        } else {
            $message = Translate::ppTags($this->l('The top bar and slider messages will be hidden for [1]1 month[/1]'), ['<strong>']);
        }
        $this->ajaxDie(json_encode([
            'status' => 'success',
            'data' => $message
        ]));
    }
}
