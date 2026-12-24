<?php

/*
 *  This file is part of SplashSync Project.
 *
 *  Copyright (C) Splash Sync  <www.splashsync.com>
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 *  For the full copyright and license information, please view the LICENSE
 *  file that was distributed with this source code.
 */

namespace Splash\Local\Services;

use Splash\Core\SplashCore as Splash;
use Splash\Local\Local;

/**
 * Manage Access to Input Reasons (Origin of Orders, Invoices & Quotes)
 *
 * Input reasons are stored in Dolibarr dictionary llx_c_input_reason: the code
 * is the stable identifier, the name is only displayed. Inactive reasons are
 * still readable on existing documents, but never proposed nor written.
 *
 * Reasons are kept in a static cache, reloaded once when an unknown reason is
 * requested (i.e. a reason added to the dictionary since the first load).
 *
 * @phpstan-type ReasonDef array{id: int, code: string, name: string, label: string, active: bool}
 */
class InputReasons
{
    /**
     * Parameter Storing the Default Input Reason ID
     */
    public const DEFAULT_REASON = "SPLASH_DEFAULT_INPUT_REASON";

    /**
     * Known Input Reasons, Indexed by ID
     *
     * @var null|array<int, ReasonDef>
     */
    private static ?array $reasons = null;

    /**
     * Check if Dolibarr Stores an Input Reason on Invoices
     *
     * @return bool
     */
    public static function isAvailableOnInvoices(): bool
    {
        return Local::dolVersionCmp("22.0.0") >= 0;
    }

    /**
     * Get Active Input Reasons Choices for Fields, Indexed by Code
     *
     * @return array<string, string>
     */
    public static function getChoices(): array
    {
        $choices = array();
        foreach (self::getReasons() as $reason) {
            if ($reason["active"]) {
                $choices[$reason["code"]] = sprintf("[%s] %s", $reason["code"], $reason["name"]);
            }
        }

        return $choices;
    }

    /**
     * Get Code of an Input Reason
     *
     * @param null|int $reasonId Dictionary ID
     *
     * @return null|string Null if reason is unknown
     */
    public static function getCode(?int $reasonId): ?string
    {
        return self::getReason($reasonId)["code"] ?? null;
    }

    /**
     * Get Name of an Input Reason, as Displayed by Dolibarr
     *
     * @param null|int $reasonId Dictionary ID
     *
     * @return null|string Null if reason is unknown
     */
    public static function getName(?int $reasonId): ?string
    {
        return self::getReason($reasonId)["name"] ?? null;
    }

    /**
     * Resolve a Received Value to an Active Input Reason ID
     *
     * The exact code is searched first, then the name (as displayed by
     * Dolibarr), then the raw dictionary label. Names are case-insensitive.
     *
     * @param null|string $value Received Input Reason Code or Name
     *
     * @return null|int Null if no reason matches
     */
    public static function resolve(?string $value): ?int
    {
        $value = trim((string) $value);
        if ("" === $value) {
            return null;
        }

        //====================================================================//
        // Search in Cache, then Reload Reasons Once
        return self::search($value, self::getReasons())
            ?? self::search($value, self::getReasons(true))
        ;
    }

    /**
     * Get Default Input Reason ID (verified as existing and active)
     *
     * @return null|int
     */
    public static function getDefaultId(): ?int
    {
        $reason = self::getReason((int) Local::getParameter(self::DEFAULT_REASON));

        return ($reason && $reason["active"]) ? $reason["id"] : null;
    }

    /**
     * Get an Input Reason Definition by ID, Reload Reasons if Unknown
     *
     * @param null|int $reasonId Dictionary ID
     *
     * @return null|ReasonDef
     */
    private static function getReason(?int $reasonId): ?array
    {
        if (empty($reasonId)) {
            return null;
        }

        return self::getReasons()[$reasonId] ?? self::getReasons(true)[$reasonId] ?? null;
    }

    /**
     * Search an Active Input Reason ID by Code, Name or Label
     *
     * @param string                $value   Received Input Reason Code or Name
     * @param array<int, ReasonDef> $reasons Known Input Reasons
     *
     * @return null|int
     */
    private static function search(string $value, array $reasons): ?int
    {
        foreach (array("code", "name", "label") as $key) {
            foreach ($reasons as $reasonId => $reason) {
                if (!$reason["active"]) {
                    continue;
                }
                $isMatch = ("code" === $key)
                    ? ($reason["code"] === $value)
                    : (mb_strtolower($reason[$key]) === mb_strtolower($value))
                ;
                if ($isMatch) {
                    return $reasonId;
                }
            }
        }

        return null;
    }

    /**
     * Get All Known Input Reasons, Indexed by ID
     *
     * @param bool $reload Force reload from database
     *
     * @return array<int, ReasonDef>
     */
    private static function getReasons(bool $reload = false): array
    {
        global $db, $langs;

        //====================================================================//
        // Already in Cache
        if (isset(self::$reasons) && !$reload) {
            return self::$reasons;
        }
        self::$reasons = array();
        $langs->load("dict");
        //====================================================================//
        // Load Reasons from Dictionary
        $sql = "SELECT rowid as id, code, label, active";
        $sql .= " FROM ".MAIN_DB_PREFIX."c_input_reason";
        $sql .= " ORDER BY rowid ASC";
        $result = $db->query($sql);
        if (!$result) {
            Splash::log()->err($db->lasterror());

            return self::$reasons;
        }

        while ($obj = $db->fetch_object($result)) {
            self::$reasons[(int) $obj->id] = array(
                "id" => (int) $obj->id,
                "code" => (string) $obj->code,
                "name" => self::translate((string) $obj->code, (string) $obj->label),
                "label" => (string) $obj->label,
                "active" => !empty($obj->active),
            );
        }
        $db->free($result);

        return self::$reasons;
    }

    /**
     * Get Displayed Name of an Input Reason, with Same Rules as Dolibarr Forms
     *
     * @param string $code  Input Reason Code
     * @param string $label Raw Dictionary Label
     *
     * @return string
     */
    private static function translate(string $code, string $label): string
    {
        global $langs;

        foreach (array($code, "DemandReasonType".$code) as $key) {
            $name = (string) $langs->transnoentities($key);
            if ($name !== $key) {
                return $name;
            }
        }

        return $label;
    }
}
