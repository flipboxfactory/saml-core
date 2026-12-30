<?php


namespace flipbox\saml\core\helpers;

use craft\base\Field;
use flipbox\saml\core\fields\AbstractExternalIdentity;
use flipbox\saml\core\services\Cp;

class MappingHelper
{
    /**
     *
     * @param Field $field
     * @return bool
     */
    public static function isSupportedField(Field $field)
    {
        return !$field instanceof AbstractExternalIdentity;
    }

    /**
     * Returns the Craft User Property values in a posted mapping that the control
     * panel doesn't offer for this plugin type (see Cp::getMappingFieldOptions()).
     *
     * @param array $mapping rows with a `craftProperty` key
     * @param bool $isIdp whether the plugin is acting as the IdP
     * @return string[] the unsupported values, empty when the mapping is valid
     */
    public static function unsupportedProperties(array $mapping, bool $isIdp): array
    {
        $allowed = array_column(
            (new Cp())->getMappingFieldOptions($isIdp),
            'value'
        );

        $unsupported = [];
        foreach ($mapping as $row) {
            $property = is_array($row) ? ($row['craftProperty'] ?? '') : null;
            if (!is_string($property) || !in_array($property, $allowed, true)) {
                $unsupported[] = is_string($property) ? $property : '(invalid)';
            }
        }

        return array_values(array_unique($unsupported));
    }
}
