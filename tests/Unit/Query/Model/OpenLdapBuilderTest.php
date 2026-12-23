<?php

namespace LdapRecord\Tests\Unit\Query\Model;

use LdapRecord\Connection;
use LdapRecord\Container;
use LdapRecord\Models\OpenLDAP\Entry;
use LdapRecord\Query\Builder;
use LdapRecord\Query\Model\OpenLdapBuilder;
use LdapRecord\Testing\LdapFake;
use LdapRecord\Tests\TestCase;

class OpenLdapBuilderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Container::addConnection(new Connection);
    }

    public function test_query_always_selects_entryuuid()
    {
        $this->assertEquals(['entryuuid', '*'], Entry::query()->getSelects());
        $this->assertEquals(['entryuuid', 'objectclass'], Entry::query()->select('entryuuid')->getSelects());
    }

    public function test_find_many_by_anr_matches_any_of_the_given_values()
    {
        $connection = new Connection([], $ldap = (new LdapFake)->shouldAllowAnyBind());

        $filter = implode(array_map(
            fn (string $attribute) => "($attribute=\\61)",
            $attributes = (new Entry)->getAnrAttributes()
        )).implode(array_map(
            fn (string $attribute) => "($attribute=\\62)",
            $attributes
        ));

        $ldap->expect([
            LdapFake::operation('search')->once()->with('', "(|$filter)", ['entryuuid', 'cn', 'objectclass'])->andReturn([]),
        ]);

        $results = (new OpenLdapBuilder(new Entry, new Builder($connection)))->findManyByAnr(['a', 'b'], ['cn']);

        $this->assertCount(0, $results);
    }

    public function test_find_many_by_anr_with_no_values_returns_no_results()
    {
        $connection = new Connection([], new LdapFake);

        $results = (new OpenLdapBuilder(new Entry, new Builder($connection)))->findManyByAnr([]);

        $this->assertCount(0, $results);
    }

    public function test_where_enabled()
    {
        $b = Entry::query()->whereEnabled();

        $this->assertEquals('(!(pwdAccountLockedTime=*))', $b->getQuery()->getQuery());
    }

    public function test_where_disabled()
    {
        $b = Entry::query()->whereDisabled();

        $this->assertEquals('(pwdAccountLockedTime=*)', $b->getQuery()->getQuery());
    }
}
