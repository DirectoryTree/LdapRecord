<?php

namespace LdapRecord\Tests\Unit\Models;

use DateTime;
use LdapRecord\Models\Casts\CastsAttributes;
use LdapRecord\Models\Casts\SerializesAttributes;
use LdapRecord\Models\Model;
use LdapRecord\Query\Collection;
use LdapRecord\Tests\TestCase;
use RuntimeException;

class ModelAttributeCastTest extends TestCase
{
    public function test_method_casts_extend_and_override_property_casts()
    {
        $model = new class extends ModelCastStub
        {
            /** {@inheritdoc} */
            protected function casts(): array
            {
                return ['INTATTRIBUTE' => 'string', 'sequence' => SequenceCastStub::class];
            }
        };

        $model->fill(['intAttribute' => '12', 'integerAttribute' => '13', 'sequence' => 14]);

        $this->assertSame('12', $model->intAttribute);
        $this->assertSame(13, $model->integerAttribute);
        $this->assertSame(['n:14'], $model->getRawAttribute('sequence'));
    }

    public function test_class_casts_can_customize_the_serialized_value()
    {
        $model = new class extends Model
        {
            protected array $casts = ['sequence' => SerializableSequenceCastStub::class];
        };

        $model->setRawAttributes(['sequence' => ['n:2']]);
        $model->sequence = 3;

        $this->assertSame(['sequence' => ['number' => 3]], $model->toArray());
        $this->assertSame(['sequence' => ['n:3']], $model->arrayToAttributes($model->toArray()));
        $this->assertSame(['sequence' => ['n:2']], $model->arrayToOriginal($model->originalToArray()));
    }

    public function test_class_casts_read_write_serialize_and_restore_both_snapshots()
    {
        $model = (new ModelWithClassCastStub)->setRawAttributes(['sequence' => ['n:2']]);

        $this->assertSame(2, $model->sequence);
        $model->sequence = 3;
        $this->assertSame(['n:3'], $model->getRawAttribute('sequence'));
        $this->assertSame(3, $model->toArray()['sequence']);
        $this->assertSame(2, $model->originalToArray()['sequence']);
        $this->assertSame(1, $model->castInitializations);

        $restored = unserialize(serialize($model));

        $this->assertSame(['n:2'], $restored->getRawOriginal('sequence'));
        $this->assertSame(['n:3'], $restored->getRawAttribute('sequence'));
        $this->assertSame(3, $restored->sequence);
        $this->assertTrue($restored->isDirty('sequence'));
    }

    public function test_boolean_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes(['boolAttribute' => ['TRUE']]);
        $this->assertTrue($model->boolAttribute);

        $model = (new ModelCastStub)->setRawAttributes(['boolAttribute' => ['FALSE']]);
        $this->assertFalse($model->boolAttribute);

        $model = (new ModelCastStub)->setRawAttributes(['booleanAttribute' => ['FALSE']]);
        $this->assertFalse($model->booleanAttribute);

        $model = (new ModelCastStub)->setRawAttributes(['booleanAttribute' => ['FALSE']]);
        $this->assertFalse($model->booleanAttribute);

        // Reverse casting

        $model->booleanAttribute = true;
        $this->assertTrue($model->booleanAttribute);
        $this->assertEquals($model->getRawAttribute('booleanAttribute'), ['TRUE']);

        $model->booleanAttribute = 'false';
        $this->assertFalse($model->booleanAttribute);
        $this->assertEquals($model->getRawAttribute('booleanAttribute'), ['FALSE']);

        // Casing differences

        $model = (new ModelCastStub)->setRawAttributes(['boolAttribute' => ['true']]);
        $this->assertTrue($model->boolAttribute);

        $model = (new ModelCastStub)->setRawAttributes(['boolAttribute' => ['false']]);
        $this->assertFalse($model->boolAttribute);

        // Variable differences

        $model = (new ModelCastStub)->setRawAttributes(['boolAttribute' => ['invalid']]);
        $this->assertTrue($model->boolAttribute);

        $model = (new ModelCastStub)->setRawAttributes(['boolAttribute' => ['']]);
        $this->assertFalse($model->boolAttribute);

        $model = (new ModelCastStub)->setRawAttributes(['boolAttribute' => []]);
        $this->assertNull($model->boolAttribute);

        $model = (new ModelCastStub);
        $this->assertNull($model->boolAttribute);
    }

    public function test_method_casts_can_depend_on_restored_model_properties()
    {
        $model = new ModelWithInstanceCastStub(SerializableSequenceCastStub::class);
        $model->setRawAttributes(['sequence' => ['n:2']]);
        $model->sequence = 3;

        $restored = unserialize(serialize($model));

        $this->assertFalse(isset($restored->label));
        $this->assertSame(['n:2'], $restored->getRawOriginal('sequence'));
        $this->assertSame(['n:3'], $restored->getRawAttribute('sequence'));
        $this->assertSame(3, $restored->sequence);
        $this->assertTrue($restored->isDirty('sequence'));
    }

    public function test_float_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes(['floatAttribute' => ['12345.6789']]);

        $this->assertIsFloat($value = $model->floatAttribute);
        $this->assertEquals(12345.6789, $value);

        // Reverse casting

        $model->floatAttribute = 12345.6789;
        $this->assertIsFloat($model->floatAttribute);
        $this->assertEquals($model->getRawAttribute('floatAttribute'), ['12345.6789']);
    }

    public function test_double_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes(['doubleAttribute' => ['1234.567']]);

        $this->assertIsFloat($value = $model->doubleAttribute);
        $this->assertEquals(1234.567, $value);

        // Reverse casting

        $model->doubleAttribute = 1234.567;
        $this->assertIsFloat($model->doubleAttribute);
        $this->assertEquals($model->getRawAttribute('doubleAttribute'), ['1234.567']);
    }

    public function test_object_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes(['objectAttribute' => ['{"foo": 1, "bar": "two"}']]);

        $this->assertIsObject($value = $model->objectAttribute);

        $object = (new \stdClass);
        $object->foo = 1;
        $object->bar = 'two';

        $this->assertEquals($object, $value);

        // Reverse casting

        $model->objectAttribute = $object;
        $this->assertIsObject($model->objectAttribute);
        $this->assertEquals($model->getRawAttribute('objectAttribute'), ['{"foo":1,"bar":"two"}']);
    }

    public function test_json_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes(['jsonAttribute' => ['{"foo": 1, "bar": "two"}']]);

        $this->assertEquals(['foo' => 1, 'bar' => 'two'], $model->jsonAttribute);

        // Reverse casting

        $model->jsonAttribute = ['foo' => 1, 'bar' => 'two'];
        $this->assertEquals(['foo' => 1, 'bar' => 'two'], $model->jsonAttribute);
        $this->assertEquals($model->getRawAttribute('jsonAttribute'), ['{"foo":1,"bar":"two"}']);
    }

    public function test_collection_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes(['collectionAttribute' => ['foo' => 1, 'bar' => 'two']]);

        $this->assertInstanceOf(Collection::class, $collection = $model->collectionAttribute);

        $this->assertEquals(['foo' => 1, 'bar' => 'two'], $collection->toArray());

        // Reverse casting

        $model->collectionAttribute = new Collection(['foo' => 1, 'bar' => 'two']);
        $this->assertInstanceOf(Collection::class, $model->collectionAttribute);
        $this->assertEquals($model->getRawAttribute('collectionAttribute'), ['{"foo":1,"bar":"two"}']);
    }

    public function test_integer_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes([
            'intAttribute' => ['1234.5678'],
            'integerAttribute' => ['1234.5678'],
        ]);

        $this->assertIsInt($model->intAttribute);
        $this->assertIsInt($model->integerAttribute);

        $this->assertEquals(1234, $model->intAttribute);
        $this->assertEquals(1234, $model->integerAttribute);

        // Reverse casting

        $model->intAttribute = 1234;
        $this->assertEquals(1234, $model->intAttribute);
        $this->assertEquals($model->getRawAttribute('intAttribute'), ['1234']);
    }

    public function test_decimal_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes(['decimalAttribute' => ['1234.5678']]);

        $this->assertIsString($value = $model->decimalAttribute);

        $this->assertEquals(1234.57, $value);

        // Reverse casting

        $model->decimalAttribute = 1234.57;
        $this->assertIsString($model->decimalAttribute);
        $this->assertEquals($model->getRawAttribute('decimalAttribute'), ['1234.57']);
    }

    public function test_ldap_datetime_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes(['ldapDateTime' => ['20201002021244Z']]);

        $this->assertEquals('Fri Oct 02 2020 02:12:44 GMT+0000', $model->ldapDateTime->toString());

        // Reverse casting

        $model->ldapDateTime = new DateTime('2020-10-02 02:12:44');
        $this->assertEquals($model->getRawAttribute('ldapDateTime'), ['20201002021244Z']);
    }

    public function test_windows_datetime_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes(['windowsDateTime' => ['20201002021618.0Z']]);

        $this->assertEquals('Fri Oct 02 2020 02:16:18 GMT+0000', $model->windowsDateTime->toString());

        // Reverse casting

        $model->windowsDateTime = new DateTime('2020-10-02 02:16:18');
        $this->assertEquals($model->getRawAttribute('windowsDateTime'), ['20201002021618.0Z']);
    }

    public function test_windows_int_datetime_attributes_are_casted()
    {
        $model = (new ModelCastStub)->setRawAttributes(['windowsIntDateTime' => ['132460789290000000']]);

        $this->assertEquals('Fri Oct 02 2020 02:22:09 GMT+0000', $model->windowsIntDateTime->toString());

        // Reverse casting

        $model->windowsIntDateTime = new DateTime('2020-10-02 02:22:09');
        $this->assertEquals($model->getRawAttribute('windowsIntDateTime'), ['132460789290000000']);
    }

    public function test_get_dates()
    {
        $dates = (new ModelCastStub)->getDates();

        $this->assertEquals([
            'createtimestamp' => 'ldap',
            'modifytimestamp' => 'ldap',
            'ldapdatetime' => 'ldap',
            'windowsdatetime' => 'windows',
            'windowsintdatetime' => 'windows-int',
        ], $dates);
    }

    public function test_get_dates_throws_exception_when_no_format_is_provided()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Invalid date cast [datetime]. A date cast must be in the format 'datetime:format'.");

        (new ModelDateCastWithNoFormatStub)->getDates();
    }
}

class ModelCastStub extends Model
{
    protected array $casts = [
        'intAttribute' => 'int',
        'integerAttribute' => 'integer',
        'floatAttribute' => 'float',
        'doubleAttribute' => 'float',
        'decimalAttribute' => 'decimal:2',

        'boolAttribute' => 'bool',
        'booleanAttribute' => 'boolean',

        'objectAttribute' => 'object',
        'jsonAttribute' => 'json',
        'collectionAttribute' => 'collection',

        'ldapDateTime' => 'datetime:ldap',
        'windowsDateTime' => 'datetime:windows',
        'windowsIntDateTime' => 'datetime:windows-int',
    ];
}

class ModelWithClassCastStub extends Model
{
    /** The number of times the model resolved its cast declarations. */
    public int $castInitializations = 0;

    /** {@inheritdoc} */
    protected function casts(): array
    {
        $this->castInitializations++;

        return ['sequence' => SequenceCastStub::class];
    }
}

class ModelWithInstanceCastStub extends Model
{
    /** An optional property omitted from serialization until initialized. */
    public string $label;

    /**
     * Create a model whose cast depends on instance configuration.
     */
    public function __construct(
        protected readonly string $sequenceCast,
    ) {
        parent::__construct();
    }

    /** {@inheritdoc} */
    protected function casts(): array
    {
        return ['sequence' => $this->sequenceCast];
    }
}

class SequenceCastStub implements CastsAttributes
{
    /** {@inheritdoc} */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        return isset($value[0]) ? (int) substr($value[0], 2) : null;
    }

    /** {@inheritdoc} */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return 'n:'.$value;
    }
}

class SerializableSequenceCastStub extends SequenceCastStub implements SerializesAttributes
{
    /** {@inheritdoc} */
    public function serialize(Model $model, string $key, mixed $value, array $attributes): array
    {
        return ['number' => $value];
    }

    /** {@inheritdoc} */
    public function deserialize(Model $model, string $key, mixed $value, array $attributes): string
    {
        return 'n:'.$value['number'];
    }
}

class ModelDateCastWithNoFormatStub extends Model
{
    protected array $casts = [
        'attribute' => 'datetime',
    ];
}
