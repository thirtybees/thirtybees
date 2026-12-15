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
abstract class InstallControllerHttp
{
    const SETTINGS_FILE = 'config/settings.inc.php';

    /**
     * File that keeps the installer available while an installation runs
     */
    const INSTALL_IN_PROGRESS_FILE = 'config/install_in_progress';

    /**
     * Maximum duration of an installation, in seconds
     */
    const INSTALL_IN_PROGRESS_VALIDITY = 86400;

    /**
     * @var string[] List of installer steps
     */
    protected static $steps = ['welcome', 'license', 'system', 'configure', 'database', 'process'];

    /**
     * @var InstallControllerHttp[]
     */
    protected static $instances = [];

    /**
     * @var string Current step
     */
    public $step;

    /**
     * @var string Last step
     */
    public $lastStep;

    /**
     * @var array List of errors
     */
    public $errors = [];

    /**
     * @var InstallSession
     */
    public $session;

    /**
     * @var InstallLanguages
     */
    public $language;

    /**
     * @var bool If false, disable next button access
     */
    public $nextButton = true;

    /**
     * @var bool If false, disable previous button access
     */
    public $previousButton = true;

    /**
     * @var InstallAbstractModel
     */
    public $model;

    /**
     * @var array Magic vars
     */
    protected $vars = [];

    /**
     * InstallControllerHttp constructor.
     *
     * @param string $step
     *
     * @throws PrestashopInstallerException
     */
    final public function __construct($step)
    {
        $this->step = $step;
        $this->session = InstallSession::getInstance();

        // Set current language
        $this->language = InstallLanguages::getInstance();
        if (isset($this->session->lang)) {
            $lang = $this->session->lang;
        } else {
            $detectLanguage = $this->language->detectLanguage();
            $lang = (isset($detectLanguage['primarytag'])) ? $detectLanguage['primarytag'] : false;
        }

        if (!in_array($lang, $this->language->getIsoList())) {
            $lang = 'en';
        }
        $this->language->setLanguage($lang);

        $this->init();
    }

    /**
     * @return void
     */
    public function init()
    {
    }

    /**
     * Returns true when config/settings.inc.php points to a working database
     * with thirty bees tables, unless an installation was started by this
     * installer recently.
     *
     * @return bool
     */
    public static function isShopInstalled()
    {
        $settingsFile = _PS_ROOT_DIR_.'/'.static::SETTINGS_FILE;
        if (!file_exists($settingsFile)) {
            return false;
        }
        if (static::isInstallationInProgress()) {
            return false;
        }

        require_once $settingsFile;
        if (!defined('_DB_SERVER_') || !defined('_DB_USER_') || !defined('_DB_PASSWD_') || !defined('_DB_NAME_') || !defined('_DB_PREFIX_')) {
            return false;
        }
        if (Db::checkConnection(_DB_SERVER_, _DB_USER_, _DB_PASSWD_, _DB_NAME_) !== 0) {
            return false;
        }
        $conn = Db::createInstance(_DB_SERVER_, _DB_USER_, _DB_PASSWD_, _DB_NAME_);
        $tables = $conn->executeS('SHOW TABLES LIKE \''.pSQL(addcslashes(_DB_PREFIX_.'configuration', '%_')).'\'');

        return !empty($tables);
    }

    /**
     * @return bool
     */
    public static function isInstallationInProgress()
    {
        $file = _PS_ROOT_DIR_.'/'.static::INSTALL_IN_PROGRESS_FILE;

        return file_exists($file) && filemtime($file) > time() - static::INSTALL_IN_PROGRESS_VALIDITY;
    }

    /**
     * Marks the start of an installation, the installer stays available
     * until the installation finishes or the marker expires
     *
     * @return void
     *
     * @throws PrestashopInstallerException
     */
    public static function startInstallation()
    {
        if (!@file_put_contents(_PS_ROOT_DIR_.'/'.static::INSTALL_IN_PROGRESS_FILE, date('Y-m-d H:i:s'))) {
            throw new PrestashopInstallerException(InstallLanguages::getInstance()->l('Cannot write file %s (check permissions)', static::INSTALL_IN_PROGRESS_FILE));
        }
    }

    /**
     * @return void
     *
     * @throws PrestashopInstallerException
     */
    public static function finishInstallation()
    {
        $file = _PS_ROOT_DIR_.'/'.static::INSTALL_IN_PROGRESS_FILE;
        if (file_exists($file) && !@unlink($file)) {
            throw new PrestashopInstallerException(InstallLanguages::getInstance()->l('Cannot delete file %s, please delete it manually', static::INSTALL_IN_PROGRESS_FILE));
        }
    }

    /**
     * Refuses to run the installer on an installed shop
     *
     * @return void
     */
    protected static function displayAlreadyInstalled()
    {
        $language = InstallLanguages::getInstance();
        $detectLanguage = $language->detectLanguage();
        $lang = isset($detectLanguage['primarytag']) ? $detectLanguage['primarytag'] : false;
        $language->setLanguage(in_array($lang, $language->getIsoList()) ? $lang : InstallLanguages::DEFAULT_ISO);
        $errors = [
            $language->l('thirty bees is already installed. Please delete the install folder.'),
            $language->l('To install again, delete the file %s first.', static::SETTINGS_FILE),
        ];
        http_response_code(403);
        include _TB_INSTALL_PATH_.'theme/views/errors.phtml';
        exit;
    }

    /**
     * @throws PrestashopInstallerException
     * @throws PrestaShopException
     */
    final public static function execute()
    {
        // catch and report all fatal errors
        register_shutdown_function([__CLASS__, 'shutdownHandler']);

        if (static::isShopInstalled()) {
            static::displayAlreadyInstalled();
        }

        $session = InstallSession::getInstance();
        if (!$session->lastStep || $session->lastStep == 'welcome') {
            Tools::generateIndex();
        }

        // Include all controllers
        foreach (self::$steps as $step) {
            if (!file_exists(_PS_INSTALL_CONTROLLERS_PATH_.'http/'.$step.'.php')) {
                throw new PrestashopInstallerException("Controller file 'http/{$step}.php' not found");
            }

            require_once _PS_INSTALL_CONTROLLERS_PATH_.'http/'.$step.'.php';
            $classname = 'InstallControllerHttp'.$step;
            self::$instances[$step] = new $classname($step);
        }

        if (!$session->lastStep || !in_array($session->lastStep, self::$steps)) {
            $session->lastStep = self::$steps[0];
        }

        // Set timezone
        if ($session->shopTimezone) {
            @date_default_timezone_set($session->shopTimezone);
        }

        // Get current step (check first if step is changed, then take it from session)
        if (Tools::getValue('step')) {
            $currentStep = Tools::getValue('step');
            $session->step = $currentStep;
        } else {
            $currentStep = (isset($session->step)) ? $session->step : self::$steps[0];
        }

        if (!in_array($currentStep, self::$steps)) {
            $currentStep = self::$steps[0];
        }

        // Validate all steps until current step. If a step is not valid, use it as current step.
        foreach (self::$steps as $checkStep) {
            // Do not validate current step
            if ($checkStep == $currentStep) {
                break;
            }

            if (!self::$instances[$checkStep]->validate()) {
                $currentStep = $checkStep;
                $session->step = $currentStep;
                $session->lastStep = $currentStep;
                break;
            }
        }

        try {
            // Submit form to go to next step
            if (Tools::getValue('submitNext')) {
                self::$instances[$currentStep]->processNextStep();

                // If current step is validated, let's go to next step
                if (self::$instances[$currentStep]->validate()) {
                    $currentStep = self::$instances[$currentStep]->findNextStep();
                }
                $session->step = $currentStep;

                // Change last step
                if (self::getStepOffset($currentStep) > self::getStepOffset($session->lastStep)) {
                    $session->lastStep = $currentStep;
                }
            } elseif (Tools::getValue('submitPrevious') && $currentStep != self::$steps[0]) {
                // Go to previous step
                $currentStep = self::$instances[$currentStep]->findPreviousStep();
                $session->step = $currentStep;
            }

            self::$instances[$currentStep]->process();
            self::$instances[$currentStep]->display();
        } catch (Throwable $e) {
            static::sendErrorResponse($e->getMessage(), $e);
        }
    }

    /**
     * Find offset of a step by name
     *
     * @param string $step Step name
     *
     * @return int
     */
    public static function getStepOffset($step)
    {
        static $flip = null;

        if (is_null($flip)) {
            $flip = array_flip(self::$steps);
        }

        return $flip[$step];
    }

    /**
     * Process form to go to next step
     */
    abstract public function processNextStep();

    /**
     * Validate current step
     */
    abstract public function validate();

    /**
     * Display current step view
     */
    abstract public function display();

    /**
     * @return void
     */
    public function process()
    {
    }

    /**
     * Get steps list
     *
     * @return array
     */
    public function getSteps()
    {
        return self::$steps;
    }

    /**
     * Make a HTTP redirection to a step
     *
     * @param string $step
     */
    public function redirect($step)
    {
        header('location: index.php?step='.$step);
        exit;
    }

    /**
     * Get translated string
     *
     * @param string $str String to translate
     * @param ... All other params will be used with sprintf
     *
     * @return string
     */
    public function l($str)
    {
        $args = func_get_args();

        return call_user_func_array([$this->language, 'l'], $args);
    }

    /**
     * Find previous step
     *
     * @return bool|string
     */
    public function findPreviousStep()
    {
        return (isset(self::$steps[$this->getStepOffset($this->step) - 1])) ? self::$steps[$this->getStepOffset($this->step) - 1] : false;
    }

    /**
     * Find next step
     *
     * @return bool|mixed
     */
    public function findNextStep()
    {
        $nextStep = (isset(self::$steps[$this->getStepOffset($this->step) + 1])) ? self::$steps[$this->getStepOffset($this->step) + 1] : false;
        if ($nextStep == 'system' && self::$instances[$nextStep]->validate()) {
            $nextStep = self::$instances[$nextStep]->findNextStep();
        }

        return $nextStep;
    }

    /**
     * Check if current step is first step in list of steps
     *
     * @return bool
     */
    public function isFirstStep()
    {
        return self::getStepOffset($this->step) == 0;
    }

    /**
     * Check if current step is last step in list of steps
     *
     * @return bool
     */
    public function isLastStep()
    {
        return self::getStepOffset($this->step) == (count(self::$steps) - 1);
    }

    /**
     * Check is given step is already finished
     *
     * @param string $step
     *
     * @return bool
     */
    public function isStepFinished($step)
    {
        return self::getStepOffset($step) < self::getStepOffset($this->getLastStep());
    }

    /**
     * @return string
     */
    public function getLastStep()
    {
        return $this->session->lastStep;
    }

    /**
     * Get link to documentation for this language
     *
     * Enter description here ...
     *
     * @return string|null
     */
    public function getDocumentationLink()
    {
        return $this->language->getInformation('documentation');
    }

    /**
     * Get link to tailored help for this language
     *
     * @return string|null
     */
    public function getTailoredHelp()
    {
        return $this->language->getInformation('tailored_help');
    }

    /**
     * Get link to forum for this language
     *
     * @return string|null
     */
    public function getForumLink()
    {
        return $this->language->getInformation('forum');
    }

    /**
     * Get link to blog for this language
     *
     * @return string|null
     */
    public function getBlogLink()
    {
        return $this->language->getInformation('blog');
    }

    /**
     * Get link to support for this language
     *
     * @return string|null
     */
    public function getSupportLink()
    {
        return $this->language->getInformation('support');
    }

    /**
     * Send AJAX response in JSON format {success: bool, message: string[]}
     *
     * @param bool $success
     * @param array $message Messages array
     */
    public function ajaxJsonAnswer($success, $message = [])
    {
        static::sendJsonResponse($success, $message);
    }

    /**
     * Sends AJAX response in JSON format {success: bool, message: string[]}
     *
     * @param boolean $success
     * @param array $message
     */
    public static function sendJsonResponse($success, $message = [])
    {
        if (!$success && empty($message)) {
            $message = print_r(@error_get_last(), true);
        }
        die(json_encode(
            [
                'success' => (bool) $success,
                'message' => $message,
            ]
        ));
    }

    /**
     * This method displays error response page
     *
     * Different output is emitted depending on request context - json for ajax
     * requests, http error page for regular requests
     *
     * @param string $error
     * @param Exception $e original exception
     * @throws PrestashopInstallerException
     */
    public static function sendErrorResponse($error, $e = null)
    {
        $isAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest');
        if ($isAjax) {
            // send ajax response for ajax requests
            static::sendJsonResponse(false, [ $error ]);
        } else {
            // throw PrestaShopInstallerException for regular requests. This exception will be
            // converted to error page by root exception handler in trystart.php
            if (!($e instanceof PrestashopInstallerException)) {
                $e = new PrestashopInstallerException($error, 0, $e);
            }
            throw $e;
        }
    }

    /**
     * Display a template
     *
     * @param string $template Template name
     * @param bool $getOutput Is true, return template html
     * @param string|null $path
     *
     * @return string
     * @throws PrestashopInstallerException
     */
    public function displayTemplate($template, $getOutput = false, $path = null)
    {
        if (!$path) {
            $path = _TB_INSTALL_PATH_.'theme/views/';
        }

        if (!file_exists($path.$template.'.phtml')) {
            throw new PrestashopInstallerException("Template '{$template}.phtml' not found");
        }

        if ($getOutput) {
            ob_start();
        }

        include($path.$template.'.phtml');

        if ($getOutput) {
            $content = ob_get_contents();
            if (ob_get_level() && ob_get_length() > 0) {
                ob_end_clean();
            }

            return $content;
        }

        return '';
    }

    /**
     * This method is called after script execution finishes or exit is called. If the script was
     * terminated because of fatal error, we will collect and send this information to the client
     *
     * @throws PrestashopInstallerException
     */
    public static function shutdownHandler()
    {
        $error = error_get_last();
        if ($error && static::isFatalError($error['type'])) {
            static::sendErrorResponse($error['message']);
        }
    }

    /**
     * Returns true, if $errno is a fatar error
     *
     * @param int $errno
     * @return bool
     */
    public static function isFatalError($errno)
    {
        return (
            $errno === E_USER_ERROR ||
            $errno === E_ERROR ||
            $errno === E_CORE_ERROR ||
            $errno === E_COMPILE_ERROR ||
            $errno === E_RECOVERABLE_ERROR
        );
    }
}
