<?php

namespace flipbox\saml\core\tests\unit\helpers;

use Codeception\Test\Unit;
use craft\elements\User;
use craft\fieldlayoutelements\CustomField;
use craft\fields\PlainText;
use craft\models\FieldLayoutTab;
use flipbox\saml\core\helpers\MappingHelper;

class MappingHelperTest extends Unit
{
    private ?PlainText $field = null;

    protected function _after(): void
    {
        if ($this->field) {
            \Craft::$app->getFields()->deleteField($this->field);
            $this->field = null;
        }
    }

    public function testNativePropertiesOfferedInTheCpAreSupported(): void
    {
        $mapping = [
            ['attributeName' => 'givenName', 'craftProperty' => 'firstName'],
            ['attributeName' => 'sn', 'craftProperty' => 'lastName'],
            ['attributeName' => 'mail', 'craftProperty' => 'email'],
            ['attributeName' => 'uid', 'craftProperty' => 'username'],
        ];

        $this->assertSame([], MappingHelper::unsupportedProperties($mapping, false));
        $this->assertSame([], MappingHelper::unsupportedProperties($mapping, true));
    }

    public function testProtectedPropertiesAreRejected(): void
    {
        $mapping = [
            ['attributeName' => 'mail', 'craftProperty' => 'email'],
            ['attributeName' => 'isAdmin', 'craftProperty' => 'admin'],
            ['attributeName' => 'isSuspended', 'craftProperty' => 'suspended'],
            ['attributeName' => 'pw', 'craftProperty' => 'newPassword'],
            ['attributeName' => 'again', 'craftProperty' => 'admin'],
        ];

        $this->assertSame(
            ['admin', 'suspended', 'newPassword'],
            MappingHelper::unsupportedProperties($mapping, false)
        );
    }

    public function testIdAndUidAreOnlySupportedWhenActingAsIdp(): void
    {
        $mapping = [
            ['attributeName' => 'a', 'craftProperty' => 'id'],
            ['attributeName' => 'b', 'craftProperty' => 'uid'],
        ];

        $this->assertSame(['id', 'uid'], MappingHelper::unsupportedProperties($mapping, false));
        $this->assertSame([], MappingHelper::unsupportedProperties($mapping, true));
    }

    public function testEmptyPropertyIsOnlySupportedWhenActingAsIdp(): void
    {
        $mapping = [['attributeName' => 'a', 'craftProperty' => '', 'templateOverride' => '{email}']];

        $this->assertSame([''], MappingHelper::unsupportedProperties($mapping, false));
        $this->assertSame([], MappingHelper::unsupportedProperties($mapping, true));
    }

    public function testMalformedRowsAreRejected(): void
    {
        $mapping = [
            'not-a-row',
            ['attributeName' => 'a', 'craftProperty' => ['email']],
        ];

        $this->assertSame(['(invalid)'], MappingHelper::unsupportedProperties($mapping, false));
    }

    public function testCustomFieldsInTheUserLayoutAreSupported(): void
    {
        $this->assertSame(
            ['department'],
            MappingHelper::unsupportedProperties([['attributeName' => 'dept', 'craftProperty' => 'department']], false)
        );

        $this->field = new PlainText(['name' => 'Department', 'handle' => 'department']);
        $this->assertTrue(\Craft::$app->getFields()->saveField($this->field));
        $layout = \Craft::$app->getFields()->getLayoutByType(User::class);
        $tab = new FieldLayoutTab(['layout' => $layout, 'name' => 'Content']);
        $tab->setElements([new CustomField($this->field)]);
        $layout->setTabs([$tab]);
        $this->assertTrue(\Craft::$app->getUsers()->saveLayout($layout));

        $this->assertSame(
            [],
            MappingHelper::unsupportedProperties([['attributeName' => 'dept', 'craftProperty' => 'department']], false)
        );
    }
}
