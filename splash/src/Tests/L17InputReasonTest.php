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

namespace Splash\Local\Tests;

use Commande;
use Exception;
use Facture;
use PHPUnit\Framework\Assert;
use Splash\Client\Splash;
use Splash\Local\Services\InputReasons;
use Splash\Models\Helpers\ObjectsHelper;
use Splash\Tests\Tools\ObjectsCase;

/**
 * Local Test Suite - Verify Origin (Input Reason) of Orders & Invoices
 */
class L17InputReasonTest extends ObjectsCase
{
    /**
     * Restore Module Default Configuration
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->setDefaultReason(null);

        parent::tearDown();
    }

    /**
     * Test Origin is Written by Code or Name & Read as Code and Name
     *
     * @dataProvider objectTypesProvider
     *
     * @param string $objectType
     *
     * @throws Exception
     *
     * @return void
     */
    public function testWriteByCodeAndName(string $objectType): void
    {
        $this->setupTest($objectType);
        $objectId = $this->createDocument($objectType, null);

        foreach (array_keys(InputReasons::getChoices()) as $code) {
            $reasonId = InputReasons::resolve($code);
            $name = InputReasons::getName($reasonId);
            Assert::assertNotEmpty($name);
            //====================================================================//
            // Write by Code, then by Name
            foreach (array($code, $name, mb_strtoupper($name)) as $value) {
                $this->updateReason($objectType, $objectId, "");
                Assert::assertNull($this->readReasonId($objectType, $objectId));
                $this->updateReason($objectType, $objectId, $value);
                Assert::assertSame($reasonId, $this->readReasonId($objectType, $objectId));
                $this->assertReason($objectType, $objectId, $code, $name);
            }
        }
    }

    /**
     * Test Default Origin is Used on Create, Write & Read
     *
     * @dataProvider objectTypesProvider
     *
     * @param string $objectType
     *
     * @throws Exception
     *
     * @return void
     */
    public function testDefaultReason(string $objectType): void
    {
        $this->setupTest($objectType);
        list($default, $other) = array_keys(InputReasons::getChoices());
        $defaultId = InputReasons::resolve($default);
        $otherId = InputReasons::resolve($other);
        //====================================================================//
        // No Default => Document is Created Without Origin
        $emptyId = $this->createDocument($objectType, null);
        Assert::assertNull($this->readReasonId($objectType, $emptyId));
        $this->assertReason($objectType, $emptyId, null, null);
        //====================================================================//
        // Read: Default is Given, but Document is Not Modified
        $this->setDefaultReason($defaultId);
        $this->assertReason($objectType, $emptyId, $default, InputReasons::getName($defaultId));
        Assert::assertNull($this->readReasonId($objectType, $emptyId));
        //====================================================================//
        // Create: Default is Stored if Nothing Received, Received Origin is Kept
        $objectId = $this->createDocument($objectType, null);
        Assert::assertSame($defaultId, $this->readReasonId($objectType, $objectId));
        $objectId = $this->createDocument($objectType, $other);
        Assert::assertSame($otherId, $this->readReasonId($objectType, $objectId));
        //====================================================================//
        // Write: Unknown Origin Never Replaces an Existing One
        $this->updateReason($objectType, $objectId, "SPL_UNKNOWN");
        Assert::assertSame($otherId, $this->readReasonId($objectType, $objectId));
        //====================================================================//
        // Write: Default is Stored for an Empty Origin
        $this->updateReason($objectType, $objectId, "");
        Assert::assertSame($defaultId, $this->readReasonId($objectType, $objectId));
        //====================================================================//
        // Write: Default is Stored for an Unknown Origin on a Document Without Origin
        $this->updateReason($objectType, $emptyId, "SPL_UNKNOWN");
        Assert::assertSame($defaultId, $this->readReasonId($objectType, $emptyId));
    }

    /**
     * Object Types Using an Origin
     *
     * @return array<string, string[]>
     */
    public function objectTypesProvider(): array
    {
        return array(
            "Order" => array("Order"),
            "Invoice" => array("Invoice"),
        );
    }

    /**
     * Setup Test Sequence & Skip Invoices if Origin is Not Stored by Dolibarr
     *
     * @param string $objectType
     *
     * @throws Exception
     *
     * @return void
     */
    private function setupTest(string $objectType): void
    {
        $this->loadLocalTestSequence("Monolangual");
        $this->setDefaultReason(null);
        Assert::assertGreaterThan(1, count(InputReasons::getChoices()));
        if (("Invoice" === $objectType) && !InputReasons::isAvailableOnInvoices()) {
            $fieldIds = array_column(Splash::object($objectType)->fields(), "id");
            Assert::assertNotContains("demand_reason_id", $fieldIds);
            $this->markTestSkipped("Origin of Invoices requires Dolibarr V22.");
        }
    }

    /**
     * Configure Module Default Origin
     *
     * @param null|int $reasonId
     *
     * @return void
     */
    private function setDefaultReason(?int $reasonId): void
    {
        global $conf;

        $conf->global->{InputReasons::DEFAULT_REASON} = (string) $reasonId;
    }

    /**
     * Read Raw Origin ID Stored in Dolibarr
     *
     * @param string $objectType
     * @param string $objectId
     *
     * @return null|int
     */
    private function readReasonId(string $objectType, string $objectId): ?int
    {
        global $db;

        $document = ("Order" === $objectType) ? new Commande($db) : new Facture($db);
        Assert::assertGreaterThan(0, $document->fetch((int) $objectId));

        return ((int) $document->demand_reason_id) ?: null;
    }

    /**
     * Verify Origin Fields Read using Splash
     *
     * @param string      $objectType
     * @param string      $objectId
     * @param null|string $code
     * @param null|string $name
     *
     * @return void
     */
    private function assertReason(string $objectType, string $objectId, ?string $code, ?string $name): void
    {
        $data = Splash::object($objectType)->get($objectId, array("demand_reason_id", "demand_reason_name"));
        Assert::assertIsArray($data);
        Assert::assertSame($code, $data["demand_reason_id"]);
        Assert::assertSame($name, $data["demand_reason_name"]);
    }

    /**
     * Update Origin of a Document using Splash
     *
     * @param string $objectType
     * @param string $objectId
     * @param string $value
     *
     * @return void
     */
    private function updateReason(string $objectType, string $objectId, string $value): void
    {
        Splash::object($objectType)->lock($objectId);
        Assert::assertSame(
            $objectId,
            Splash::object($objectType)->set($objectId, array("demand_reason_id" => $value))
        );
    }

    /**
     * Create a Document, With or Without Origin
     *
     * @param string      $objectType
     * @param null|string $value
     *
     * @throws Exception
     *
     * @return string
     */
    private function createDocument(string $objectType, ?string $value): string
    {
        $overrides = array(
            "socid" => ObjectsHelper::encode("ThirdParty", $this->createObject("ThirdParty")),
        );
        if (null !== $value) {
            $overrides["demand_reason_id"] = $value;
        }

        return $this->createObject($objectType, $overrides);
    }

    /**
     * Create an Object with Fake Data
     *
     * @param string                     $objectType
     * @param array<string, null|string> $overrides
     *
     * @throws Exception
     *
     * @return string
     */
    private function createObject(string $objectType, array $overrides = array()): string
    {
        $fakeData = $this->fakeObjectData($this->fakeFieldsList($objectType, array(), true));
        unset($fakeData["demand_reason_id"]);

        Splash::object($objectType)->lock();
        $objectId = Splash::object($objectType)->set(null, array_merge($fakeData, $overrides));
        Assert::assertIsString($objectId);
        $this->addTestedObject($objectType, $objectId);

        return $objectId;
    }
}
