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

namespace Splash\Local\Objects\Common;

use Splash\Core\SplashCore as Splash;
use Splash\Local\Services\InputReasons;

/**
 * Access to Origin (Input Reason) of Orders, Invoices & Quotes
 *
 * Exposed as the Sales Channel of the document. The code field also accepts
 * the name of an origin. When a document has no origin, the default origin
 * of the module is given.
 */
trait InputReasonTrait
{
    /**
     * Build Input Reason Fields using FieldFactory
     *
     * @return void
     */
    protected function buildInputReasonFields(): void
    {
        global $langs;

        if (!$this->isInputReasonAvailable()) {
            return;
        }
        //====================================================================//
        // Origin Code
        $this->fieldsFactory()->create(SPL_T_VARCHAR)
            ->identifier("demand_reason_id")
            ->name($langs->trans("Source")." (Code)")
            ->description("Origin code. The name of an origin is also accepted.")
            ->microData("https://schema.org/SalesChannel", "identifier")
            ->addChoices(InputReasons::getChoices())
            ->setPreferRead()
        ;
        //====================================================================//
        // Origin Name
        $this->fieldsFactory()->create(SPL_T_VARCHAR)
            ->identifier("demand_reason_name")
            ->name($langs->trans("Source"))
            ->microData("https://schema.org/SalesChannel", "name")
            ->isReadOnly()
        ;
    }

    /**
     * Read requested Field
     *
     * @param string $key       Input List Key
     * @param string $fieldName Field Identifier / Name
     *
     * @return void
     */
    protected function getInputReasonFields(string $key, string $fieldName): void
    {
        //====================================================================//
        // READ Fields
        switch ($fieldName) {
            case 'demand_reason_id':
                $this->out[$fieldName] = InputReasons::getCode(
                    $this->getInputReasonId() ?? InputReasons::getDefaultId()
                );

                break;
            case 'demand_reason_name':
                $this->out[$fieldName] = InputReasons::getName(
                    $this->getInputReasonId() ?? InputReasons::getDefaultId()
                );

                break;
            default:
                return;
        }

        unset($this->in[$key]);
    }

    /**
     * Write Given Fields
     *
     * @param string      $fieldName Field Identifier / Name
     * @param null|string $fieldData Field Data
     *
     * @return void
     */
    protected function setInputReasonFields(string $fieldName, ?string $fieldData): void
    {
        //====================================================================//
        // WRITE Field
        switch ($fieldName) {
            case 'demand_reason_id':
                $this->setInputReason(trim((string) $fieldData));

                break;
            default:
                return;
        }

        unset($this->in[$fieldName]);
    }

    /**
     * Pre-Setup Default Origin on a New Object, Before Creation in Database
     *
     * @return void
     */
    private function setDefaultInputReason(): void
    {
        $defaultId = InputReasons::getDefaultId();
        if ($defaultId && $this->isInputReasonAvailable()) {
            $this->setSimple("demand_reason_id", $defaultId);
        }
    }

    /**
     * Check if Dolibarr Stores an Origin on this Type of Object
     *
     * @return bool
     */
    private function isInputReasonAvailable(): bool
    {
        return ("facture" !== static::$extraFieldsType) || InputReasons::isAvailableOnInvoices();
    }

    /**
     * Get Origin ID Stored on Current Object
     *
     * @return null|int
     */
    private function getInputReasonId(): ?int
    {
        return ((int) $this->object->demand_reason_id) ?: null;
    }

    /**
     * Update Origin from a Received Code or Name
     *
     * An empty value sets the default origin. An unknown or inactive origin
     * never replaces an existing one.
     *
     * @param string $value Received Origin Code or Name
     *
     * @return void
     */
    private function setInputReason(string $value): void
    {
        $currentId = $this->getInputReasonId();
        //====================================================================//
        // Same Origin, Even if Disabled Since
        if ($currentId && (InputReasons::getCode($currentId) === $value)) {
            return;
        }
        //====================================================================//
        // Resolve Received Code or Name
        $reasonId = InputReasons::resolve($value);
        if (!$reasonId && ("" !== $value)) {
            Splash::log()->war(sprintf("Unknown or inactive Origin %s, skipped", $value));
            $reasonId = $currentId;
        }
        $reasonId ??= InputReasons::getDefaultId();
        //====================================================================//
        // No Changes
        if ($reasonId === $currentId) {
            return;
        }
        //====================================================================//
        // Invoices: Origin is Ignored by Dolibarr Generic Update, a Dedicated Setter is Used
        if (method_exists($this->object, "setInputReason")) {
            if ($this->object->setInputReason((int) $reasonId, 1) <= 0) {
                $this->catchDolibarrErrors();
            }

            return;
        }
        $this->setSimple("demand_reason_id", $reasonId);
    }
}
