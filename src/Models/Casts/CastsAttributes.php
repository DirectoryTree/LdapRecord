<?php

namespace LdapRecord\Models\Casts;

use LdapRecord\Models\Model;

/**
 * Convert between raw LDAP values and the value exposed by a model attribute.
 */
interface CastsAttributes
{
    /**
     * Transform the raw LDAP values for the key into a model attribute value.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed;

    /**
     * Convert an assigned model value into a single LDAP value or a map of
     * attribute names to values. To store multiple values for one attribute,
     * return them under its key, for example, [$key => $values].
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): mixed;
}
