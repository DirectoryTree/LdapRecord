<?php

namespace LdapRecord\Models\Casts;

use LdapRecord\Models\Model;

/**
 * Customize how a class cast is serialized and restored with its model.
 */
interface SerializesAttributes
{
    /**
     * Convert the value returned by the cast's get method to its array or JSON representation.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function serialize(Model $model, string $key, mixed $value, array $attributes): mixed;

    /**
     * Restore the raw LDAP value or list of values for this key from the serialized attributes.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function deserialize(Model $model, string $key, mixed $value, array $attributes): mixed;
}
