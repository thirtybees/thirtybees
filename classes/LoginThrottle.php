<?php
/**
 * Copyright (C) 2026 thirty bees
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/osl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@thirtybees.com so we can send you a copy immediately.
 *
 * @author    thirty bees <contact@thirtybees.com>
 * @copyright 2026 thirty bees
 * @license   Open Software License (OSL 3.0)
 */

/**
 * Class LoginThrottleCore
 *
 * Counts failed sign-in attempts and password reset requests per account and
 * per IP address, and tells when further attempts have to wait. Accounts are
 * stored as a hash of the lowercased email address.
 */
class LoginThrottleCore
{
    const CONTEXT_CUSTOMER = 'customer';
    const CONTEXT_EMPLOYEE = 'employee';
    const CONTEXT_PASSWORD = 'password';

    /**
     * Period in seconds in which attempts are counted
     */
    const WINDOW = 900;

    /**
     * Rows older than this many seconds are removed
     */
    const RETENTION = 86400;

    /**
     * Maximum number of attempts within the window, per context:
     * [same account from same IP, same IP, same account]
     */
    const LIMITS = [
        self::CONTEXT_CUSTOMER => [5, 20, 50],
        self::CONTEXT_EMPLOYEE => [5, 20, 50],
        self::CONTEXT_PASSWORD => [3, 10, 5],
    ];

    /**
     * Returns true when no more attempts are allowed for this account or IP
     *
     * @param string $context
     * @param string $account email address
     * @param string|null $ip
     *
     * @return bool
     *
     * @throws PrestaShopException
     */
    public static function isBlocked($context, $account, $ip = null)
    {
        $limits = static::getLimits($context);
        $identifier = static::getIdentifier($account);
        $ip = static::getIp($ip);

        $row = Db::getInstance()->getRow(
            (new DbQuery())
                ->select('SUM(`identifier` = \''.pSQL($identifier).'\' AND `ip` = \''.pSQL($ip).'\') AS `pair`')
                ->select('SUM(`ip` = \''.pSQL($ip).'\') AS `ip`')
                ->select('SUM(`identifier` = \''.pSQL($identifier).'\') AS `account`')
                ->from('login_failure')
                ->where('`context` = \''.pSQL($context).'\'')
                ->where('`date_add` > \''.pSQL(date('Y-m-d H:i:s', time() - static::WINDOW)).'\'')
                ->where('`identifier` = \''.pSQL($identifier).'\' OR `ip` = \''.pSQL($ip).'\'')
        );
        if (!is_array($row)) {
            return false;
        }

        return (int) $row['pair'] >= $limits[0]
            || (int) $row['ip'] >= $limits[1]
            || (int) $row['account'] >= $limits[2];
    }

    /**
     * Records a failed attempt, or for the password context a request
     *
     * @param string $context
     * @param string $account email address
     * @param string|null $ip
     *
     * @return void
     *
     * @throws PrestaShopException
     */
    public static function registerFailure($context, $account, $ip = null)
    {
        static::getLimits($context);
        $conn = Db::getInstance();
        $conn->delete('login_failure', '`date_add` < \''.pSQL(date('Y-m-d H:i:s', time() - static::RETENTION)).'\'');
        $inserted = $conn->insert(
            'login_failure',
            [
                'context'    => pSQL($context),
                'identifier' => pSQL(static::getIdentifier($account)),
                'ip'         => pSQL(static::getIp($ip)),
                'date_add'   => date('Y-m-d H:i:s'),
            ]
        );
        if (!$inserted) {
            throw new PrestaShopException('Failed to record login attempt');
        }
    }

    /**
     * Forgets the failed attempts of this account from this IP, after a
     * successful sign-in
     *
     * @param string $context
     * @param string $account email address
     * @param string|null $ip
     *
     * @return void
     *
     * @throws PrestaShopException
     */
    public static function clearFailures($context, $account, $ip = null)
    {
        static::getLimits($context);
        Db::getInstance()->delete(
            'login_failure',
            '`context` = \''.pSQL($context).'\' AND `identifier` = \''.pSQL(static::getIdentifier($account)).'\' AND `ip` = \''.pSQL(static::getIp($ip)).'\''
        );
    }

    /**
     * @param string $context
     *
     * @return int[]
     *
     * @throws PrestaShopException
     */
    protected static function getLimits($context)
    {
        if (!isset(static::LIMITS[$context])) {
            throw new PrestaShopException('Unknown login throttle context: '.$context);
        }

        return static::LIMITS[$context];
    }

    /**
     * @param string $account
     *
     * @return string
     */
    protected static function getIdentifier($account)
    {
        return hash('sha256', mb_strtolower(trim((string) $account)));
    }

    /**
     * @param string|null $ip
     *
     * @return string
     */
    protected static function getIp($ip)
    {
        if (is_null($ip)) {
            $ip = Tools::getRemoteAddr();
        }

        return substr((string) $ip, 0, 45);
    }
}
