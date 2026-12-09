<?php

namespace LdapRecord\Models\Casts;

use LdapRecord\Models\Model;

interface SerializesAttributes
{
    public function serialize(Model $model, string $key, mixed $value, array $attributes): mixed;

    /**
     * Restore the raw LDAP value from a serialized model snapshot.
     */
    public function deserialize(Model $model, string $key, mixed $value, array $attributes): mixed;
}
