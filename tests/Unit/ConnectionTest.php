<?php

namespace LdapRecord\Tests\Unit;

use Carbon\Carbon;
use LdapRecord\Auth\BindException;
use LdapRecord\Auth\Guard;
use LdapRecord\Auth\PasswordRequiredException;
use LdapRecord\Auth\UsernameRequiredException;
use LdapRecord\Configuration\DomainConfiguration;
use LdapRecord\Connection;
use LdapRecord\Exceptions\AlreadyExistsException;
use LdapRecord\Exceptions\ConstraintViolationException;
use LdapRecord\Exceptions\InsufficientAccessException;
use LdapRecord\Ldap;
use LdapRecord\LdapRecordException;
use LdapRecord\LdapResultResponse;
use LdapRecord\Query\Builder;
use LdapRecord\Testing\LdapFake;
use LdapRecord\Tests\TestCase;
use Mockery as m;

class ConnectionTest extends TestCase
{
    public function test_connection_defaults()
    {
        $conn = new Connection;

        $this->assertInstanceOf(Ldap::class, $conn->getLdapConnection());
        $this->assertInstanceOf(DomainConfiguration::class, $conn->getConfiguration());
        $this->assertEquals($conn->getConfiguration()->all(), (new DomainConfiguration)->all());
    }

    public function test_ldap_connection_can_be_set()
    {
        $conn = new Connection([]);

        $conn->setLdapConnection($ldap = new LdapFake);

        $this->assertEquals($ldap, $conn->getLdapConnection());
    }

    public function test_configuration_can_be_set()
    {
        $conn = new Connection;
        $conn->setConfiguration(['hosts' => ['foo', 'bar']]);
        $this->assertEquals(['foo', 'bar'], $conn->getConfiguration()->get('hosts'));
    }

    public function test_connections_can_create_auth_instance()
    {
        $this->assertInstanceOf(Guard::class, (new Connection)->auth());
    }

    public function test_connections_creating_auth_instance_are_initialized()
    {
        $ldap = m::mock(Ldap::class);

        $ldap->shouldReceive('isConnected')->once()->andReturnFalse();
        $ldap->shouldReceive('setOptions')->once();
        $ldap->shouldReceive('connect')->once();

        $conn = new Connection([]);

        $conn->setLdapConnection($ldap);

        $conn->auth();
    }

    public function test_connections_creating_auth_instance_that_are_connected_are_not_initialized()
    {
        $ldap = m::mock(Ldap::class);

        $ldap->shouldReceive('isConnected')->once()->andReturnTrue();
        $ldap->shouldNotReceive('setOptions');
        $ldap->shouldNotReceive('connect');

        $conn = new Connection([]);

        $conn->setLdapConnection($ldap);

        $conn->auth();
    }

    public function test_connections_can_create_queries()
    {
        $this->assertInstanceOf(Builder::class, (new Connection)->query());
    }

    public function test_connections_can_be_replicated()
    {
        $conn = new Connection;

        $replicate = $conn->replicate();

        $this->assertInstanceOf(Connection::class, $replicate);

        $this->assertFalse($conn === $replicate);

        $this->assertTrue($conn->getConfiguration() === $replicate->getConfiguration());
        $this->assertFalse($conn->getLdapConnection() === $replicate->getLdapConnection());
    }

    public function test_plain_protocol_and_port_is_used_when_tls_is_disabled()
    {
        $conn = new Connection(['hosts' => ['127.0.0.1'], 'use_tls' => false]);

        $conn->initialize();

        $this->assertEquals('ldap://127.0.0.1:389', $conn->getLdapConnection()->getHost());
    }

    public function test_tls_protocol_and_port_is_used_when_enabled()
    {
        $conn = new Connection(['hosts' => ['127.0.0.1'], 'use_tls' => true]);

        $conn->initialize();

        $this->assertEquals('ldaps://127.0.0.1:636', $conn->getLdapConnection()->getHost());
    }

    public function test_reinitialize_using_tls_swaps_protocol_and_port()
    {
        $conn = new Connection(['hosts' => ['127.0.0.1']]);

        $conn->initialize();

        $this->assertEquals('ldap://127.0.0.1:389', $conn->getLdapConnection()->getHost());

        $conn->getConfiguration()->set('use_tls', true);

        $conn->initialize();

        $this->assertEquals('ldaps://127.0.0.1:636', $conn->getLdapConnection()->getHost());
    }

    public function test_configured_non_standard_port_is_used_when_tls_is_enabled()
    {
        $conn = new Connection(['hosts' => ['127.0.0.1'], 'port' => 123, 'use_tls' => true]);

        $conn->initialize();

        $this->assertEquals('ldaps://127.0.0.1:123', $conn->getLdapConnection()->getHost());
    }

    public function test_ldap_connection_can_be_set_without_initialization()
    {
        $conn = new Connection(['hosts' => ['127.0.0.1'], 'port' => 123, 'use_tls' => true]);

        $ldap = new Ldap;

        $this->assertEquals('', $ldap->getHost());

        $conn->setLdapConnection($ldap);

        $this->assertNull($ldap->getHost());
    }

    public function test_is_connected()
    {
        $ldap = (new LdapFake)
            ->expect(LdapFake::operation('isBound')->once()->andReturnTrue());

        $this->assertTrue((new Connection([], $ldap))->isConnected());

        $ldap = (new LdapFake)
            ->expect(LdapFake::operation('isBound')->once()->andReturnFalse());

        $this->assertFalse((new Connection([], $ldap))->isConnected());
    }

    public function test_reconnect_initializes_connection()
    {
        $ldap = (new LdapFake)
            ->expect(LdapFake::operation('close')->once()->andReturnTrue())
            ->expect(LdapFake::operation('ssl')->twice()->andReturnTrue())
            ->expect(LdapFake::operation('bind')->once()->with('foo', 'bar')->andReturnResponse());

        $conn = new Connection([
            'hosts' => ['127.0.0.1'],
            'use_tls' => true,
            'username' => 'foo',
            'password' => 'bar',
        ], $ldap);

        $conn->reconnect();

        $this->assertEquals('ldaps://127.0.0.1:636', $conn->getLdapConnection()->getHost());
    }

    public function test_auth_username_failure()
    {
        $conn = new Connection;
        $this->expectException(UsernameRequiredException::class);
        $conn->auth()->attempt('', 'password');
    }

    public function test_auth_password_failure()
    {
        $conn = new Connection;
        $this->expectException(PasswordRequiredException::class);
        $conn->auth()->attempt('username', '');
    }

    public function test_auth_failure()
    {
        $ldap = (new LdapFake)
            ->expect(LdapFake::operation('bind')->once()->with('username', 'password')->andReturnErrorResponse())
            ->expect(LdapFake::operation('bind')->once()->with('foo', 'bar')->andReturnResponse());

        $conn = new Connection([
            'username' => 'foo',
            'password' => 'bar',
        ], $ldap);

        $this->assertFalse($conn->auth()->attempt('username', 'password'));
        $this->assertTrue($conn->isConnected());
    }

    public function test_auth_passes_with_rebind()
    {
        $ldap = (new LdapFake)
            ->expect(LdapFake::operation('bind')->once()->with('username', 'password')->andReturnResponse())
            ->expect(LdapFake::operation('bind')->once()->with('foo', 'bar')->andReturnResponse());

        $conn = new Connection([
            'username' => 'foo',
            'password' => 'bar',
        ], $ldap);

        $this->assertTrue($conn->auth()->attempt('username', 'password'));
        $this->assertTrue($conn->isConnected());
    }

    public function test_auth_rebind_failure()
    {
        $this->expectException(BindException::class);

        $ldap = (new LdapFake)
            ->expect(LdapFake::operation('bind')->once()->with('username', 'password')->andReturnResponse())
            ->expect(LdapFake::operation('bind')->once()->with('foo', 'bar')->andReturnErrorResponse());

        $conn = new Connection([
            'username' => 'foo',
            'password' => 'bar',
        ], $ldap);

        $conn->auth()->attempt('username', 'password');
    }

    public function test_auth_passes_without_rebind()
    {
        $ldap = (new LdapFake)
            ->expect(LdapFake::operation('bind')->once()->with('username', 'password')->andReturnResponse());

        $conn = new Connection([
            'username' => 'test',
            'password' => 'test',
        ], $ldap);

        $this->assertTrue($conn->auth()->attempt('username', 'password', true));
        $this->assertTrue($conn->isConnected());
    }

    public function test_connections_are_setup()
    {
        $ldap = (new LdapFake)
            ->expect([
                LdapFake::operation('setOption')->with(LDAP_OPT_PROTOCOL_VERSION, 3)->once()->andReturnTrue(),
                LdapFake::operation('setOption')->with(LDAP_OPT_NETWORK_TIMEOUT, 5)->once()->andReturnTrue(),
                LdapFake::operation('setOption')->with(LDAP_OPT_REFERRALS, 0)->once()->andReturnTrue(),
            ]);

        (new Connection(['hosts' => ['foo', 'bar']], $ldap))->initialize();
    }

    public function test_reconnect()
    {
        $ldap = (new LdapFake)
            ->expect(LdapFake::operation('close')->once()->andReturnTrue())
            ->expect(LdapFake::operation('connect')->twice()->andReturnTrue())
            ->expect(LdapFake::operation('bind')->once()->with('foo', 'bar')->andReturnResponse());

        $conn = new Connection([
            'username' => 'foo',
            'password' => 'bar',
        ], $ldap);

        $conn->reconnect();
    }

    public function test_ldap_operations_can_be_executed_with_connections()
    {
        $ldap = (new LdapFake)
            ->expect(LdapFake::operation('bind')->andReturnResponse());

        $conn = new Connection([], $ldap);

        $executed = false;

        $returned = $conn->run(function ($ldap) use (&$executed) {
            $this->assertInstanceOf(LdapFake::class, $ldap);

            return $executed = true;
        });

        $this->assertTrue($executed);
        $this->assertTrue($returned);
    }

    public function test_connections_can_change_passwords()
    {
        $ldap = (new LdapFake)->expect([
            LdapFake::operation('startTLS')->once()->andReturnTrue(),
            LdapFake::operation('bind')->once()
                ->with('cn=jdoe,dc=local,dc=com', 'secret')->andReturnResponse(),
            LdapFake::operation('exopPasswd')->once()
                ->with('cn=jdoe,dc=local,dc=com', 'secret', 'new-secret')
                ->andReturnTrue(),
            LdapFake::operation('close')->once()->andReturnTrue(),
        ]);

        $primaryLdap = (new LdapFake)->expect([
            LdapFake::operation('startTLS')->once()->andReturnTrue(),
            LdapFake::operation('bind')->once()
                ->with('cn=admin,dc=local,dc=com', 'admin-secret')->andReturnResponse(),
        ]);

        $config = [
            'username' => 'cn=admin,dc=local,dc=com',
            'password' => 'admin-secret',
            'use_starttls' => true,
        ];

        $replica = m::mock(Connection::class.'[replicate]', [$config, $ldap]);
        $connection = m::mock(Connection::class.'[replicate]', [$config, $primaryLdap]);
        $connection->shouldReceive('replicate')->once()->andReturn($replica);
        $connection->connect();

        $this->assertTrue(
            $connection->changePassword('cn=jdoe,dc=local,dc=com', 'secret', 'new-secret')
        );

        $this->assertTrue($primaryLdap->isBound());
        $this->assertTrue($primaryLdap->isSecure());
        $this->assertFalse($ldap->isConnected());
        $ldap->assertMinimumExpectationCounts();
        $primaryLdap->assertMinimumExpectationCounts();
    }

    public function test_password_changes_disconnect_when_the_user_bind_fails()
    {
        $ldap = (new LdapFake)->expect([
            LdapFake::operation('bind')->once()
                ->with('cn=jdoe,dc=local,dc=com', 'wrong-secret')->andReturnResponse(49),
            LdapFake::operation('close')->once()->andReturnTrue(),
        ]);

        $replica = m::mock(Connection::class.'[replicate]', [[], $ldap]);
        $connection = m::mock(Connection::class.'[replicate]', [[]]);
        $connection->shouldReceive('replicate')->once()->andReturn($replica);

        $this->expectException(BindException::class);

        try {
            $connection->changePassword('cn=jdoe,dc=local,dc=com', 'wrong-secret', 'new-secret');
        } finally {
            $this->assertFalse($ldap->isConnected());
            $ldap->assertMinimumExpectationCounts();
        }
    }

    public function test_connections_can_return_a_generated_password()
    {
        $ldap = (new LdapFake)->expect([
            LdapFake::operation('bind')->once()
                ->with('cn=jdoe,dc=local,dc=com', 'secret')->andReturnResponse(),
            LdapFake::operation('exopPasswd')->once()
                ->with('cn=jdoe,dc=local,dc=com', 'secret', '')->andReturn('generated-secret'),
            LdapFake::operation('close')->once()->andReturnTrue(),
        ]);

        $replica = m::mock(Connection::class.'[replicate]', [[], $ldap]);
        $connection = m::mock(Connection::class.'[replicate]', [[]]);
        $connection->shouldReceive('replicate')->once()->andReturn($replica);

        $this->assertEquals('generated-secret', $connection->changePassword('cn=jdoe,dc=local,dc=com', 'secret', ''));
        $this->assertFalse($ldap->isConnected());
        $ldap->assertMinimumExpectationCounts();
    }

    public function test_password_changes_disconnect_when_the_extended_operation_fails()
    {
        $ldap = (new LdapFake)->expect([
            LdapFake::operation('bind')->once()->andReturnResponse(),
            LdapFake::operation('exopPasswd')->once()->andThrow('Password policy rejected the change.'),
            LdapFake::operation('close')->once()->andReturnTrue(),
        ]);

        $replica = m::mock(Connection::class.'[replicate]', [[], $ldap]);
        $connection = m::mock(Connection::class.'[replicate]', [[]]);
        $connection->shouldReceive('replicate')->once()->andReturn($replica);

        $this->expectException(LdapRecordException::class);
        $this->expectExceptionMessage('Password policy rejected the change.');

        try {
            $connection->changePassword('cn=jdoe,dc=local,dc=com', 'secret', 'new-secret');
        } finally {
            $this->assertFalse($ldap->isConnected());
            $ldap->assertMinimumExpectationCounts();
        }
    }

    public function test_operation_is_not_run_when_the_initial_starttls_upgrade_fails()
    {
        $ldap = (new LdapFake)->expect(
            LdapFake::operation('startTLS')->once()->andThrow("Can't contact LDAP server")
        );

        $conn = new Connection(['use_starttls' => true], $ldap);

        $this->expectException(LdapRecordException::class);
        $this->expectExceptionMessage("Can't contact LDAP server");

        $conn->run(function () {
            $this->fail('The operation ran after StartTLS failed.');
        });
    }

    public function test_operation_runs_on_a_fallback_host_after_starttls_and_bind_succeed()
    {
        $ldap = (new LdapFake)->expect([
            LdapFake::operation('startTLS')->once()->andThrow("Can't contact LDAP server"),
            LdapFake::operation('startTLS')->once()->andReturnTrue(),
            LdapFake::operation('bind')->once()->with('user', 'secret')->andReturnResponse(),
        ]);

        $conn = new Connection([
            'hosts' => ['primary', 'fallback'],
            'use_starttls' => true,
            'username' => 'user',
            'password' => 'secret',
        ], $ldap);

        $host = $conn->run(function ($ldap) {
            $this->assertTrue($ldap->isSecure());
            $this->assertTrue($ldap->isBound());

            return $ldap->getHost();
        });

        $this->assertSame('ldap://fallback:389', $host);
        $ldap->assertMinimumExpectationCounts();
    }

    public function test_ran_ldap_operations_are_retried_when_connection_is_lost()
    {
        $ldap = (new LdapFake)
            ->expect(LdapFake::operation('close')->times(3)->andReturnTrue())
            ->expect(LdapFake::operation('connect')->times(4)->andReturnTrue())
            ->expect(LdapFake::operation('bind')->andReturnResponse());

        $conn = new Connection([
            'hosts' => ['foo', 'bar', 'baz'],
        ], $ldap);

        $called = 0;

        $executed = $conn->run(function () use (&$called) {
            $called++;

            if ($called <= 3) {
                throw new LdapRecordException("Can't contact LDAP server");
            }

            return $called === 4;
        });

        $attempted = $conn->attempted();

        $this->assertTrue($executed);
        $this->assertTrue($conn->isConnected());
        $this->assertCount(2, $attempted);
        $this->assertArrayNotHasKey('baz', $attempted);
        $this->assertInstanceOf(Carbon::class, $attempted['foo']);
        $this->assertInstanceOf(Carbon::class, $attempted['bar']);
    }

    public function test_ran_ldap_operations_are_not_retried_when_other_exception_is_thrown()
    {
        $conn = new Connection;

        $this->expectException(\Exception::class);

        $conn->run(function () {
            throw new \Exception;
        });
    }

    public function test_exception_is_transformed_when_already_exists_error_is_returned()
    {
        $ldap = (new LdapFake)->expect(['bind' => new LdapResultResponse]);

        $conn = new Connection([], $ldap);

        $this->expectException(AlreadyExistsException::class);

        $conn->run(function () {
            throw new LdapRecordException('Already exists');
        });
    }

    public function test_exception_is_transformed_when_insufficient_access_error_is_returned()
    {
        $ldap = (new LdapFake)->expect(['bind' => new LdapResultResponse]);

        $conn = new Connection([], $ldap);

        $this->expectException(InsufficientAccessException::class);

        $conn->run(function () {
            throw new LdapRecordException('Insufficient access');
        });
    }

    public function test_exception_is_transformed_when_constraint_violation_error_is_returned()
    {
        $ldap = (new LdapFake)->expect(['bind' => new LdapResultResponse]);

        $conn = new Connection([], $ldap);

        $this->expectException(ConstraintViolationException::class);

        $conn->run(function () {
            throw new LdapRecordException('Constraint violation');
        });
    }
}
