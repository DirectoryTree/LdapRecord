<?php

namespace LdapRecord\Models\Casts;

use LdapRecord\Models\Model;

interface CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed;

    /**
     * Return a single LDAP value or a map of attribute names to values.
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): mixed;
}
