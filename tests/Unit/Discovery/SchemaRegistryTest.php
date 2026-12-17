<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Discovery;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Turker\LaravelApiSpecs\AST\ResourceParser;
use Turker\LaravelApiSpecs\Discovery\ClassFileScanner;
use Turker\LaravelApiSpecs\Discovery\FormRequestDiscovery;
use Turker\LaravelApiSpecs\Discovery\ModelDiscovery;
use Turker\LaravelApiSpecs\Discovery\SchemaRegistry;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use Turker\LaravelApiSpecs\Tests\Fixtures\Schemas\OrderItem;
use Turker\LaravelApiSpecs\Tests\Fixtures\Schemas\StoreUserRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Schemas\User;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(SchemaRegistry::class)]
final class SchemaRegistryTest extends TestCase
{
    private function registry(): SchemaRegistry
    {
        $report = new DiscoveryReport();
        $registry = new SchemaRegistry(
            $report,
            new ClassFileScanner(),
            new ModelDiscovery($report),
            new ResourceParser(),
            new FormRequestDiscovery($report, $this->app),
        );
        $registry->collectDirectories([dirname(__DIR__, 2) . '/Fixtures/Schemas']);
        $registry->resolveAll();

        return $registry;
    }

    #[Test]
    public function itResolvesPropertyLevelFieldsWithInferredTypesAndNullability(): void
    {
        $registry = $this->registry();
        $address = $registry->schemas()['Address'];

        $this->assertSame('object', $address['type']);
        $this->assertSame('Kullanıcı adres bilgisi', $address['description']);
        $this->assertSame(['type' => 'string', 'example' => 'İstanbul'], $address['properties']['city']);
        $this->assertSame(['type' => 'string', 'example' => 'Kadıköy'], $address['properties']['district']);
        $this->assertSame(
            ['type' => ['string', 'null'], 'example' => '34710'],
            $address['properties']['postalCode'],
        );
        $this->assertSame(['city', 'district'], $address['required']);
    }

    #[Test]
    public function itCollectsSeveralDefinitionsFromASingleClassInSourceOrder(): void
    {
        $schemas = $this->registry()->schemas();

        $this->assertSame(['created_at', 'updated_at'], array_keys($schemas['Timestamps']['properties']));
        $this->assertSame(
            ['type' => 'string', 'example' => '2025-05-01T12:00:00Z'],
            $schemas['Timestamps']['properties']['created_at'],
        );
        $this->assertSame(['type' => ['string', 'null']], $schemas['Timestamps']['properties']['updated_at']);
        $this->assertSame(['created_at'], $schemas['Timestamps']['required']);

        $this->assertSame(['created_by', 'ip_address'], array_keys($schemas['AuditMeta']['properties']));
        $this->assertSame(['type' => 'integer', 'example' => 42], $schemas['AuditMeta']['properties']['created_by']);
        $this->assertSame(['created_by', 'ip_address'], $schemas['AuditMeta']['required']);
    }

    #[Test]
    public function itResolvesModelDefinitionAndArrayItemReferences(): void
    {
        $registry = $this->registry();
        $schemas = $registry->schemas();
        $summary = $schemas['OrderSummary'];

        $this->assertSame(['type' => 'integer', 'example' => 1054], $summary['properties']['orderId']);
        $this->assertSame(['$ref' => '#/components/schemas/User'], $summary['properties']['customer']);
        $this->assertSame(['$ref' => '#/components/schemas/Address'], $summary['properties']['shippingAddress']);
        $this->assertSame(
            ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/OrderItem']],
            $summary['properties']['items'],
        );
        $this->assertSame(['orderId', 'customer', 'shippingAddress', 'items'], $summary['required']);

        $this->assertArrayHasKey('User', $schemas);
        $this->assertArrayHasKey('email', $schemas['User']['properties']);
        $this->assertArrayNotHasKey('password', $schemas['User']['properties']);

        $this->assertArrayHasKey('OrderItem', $schemas);
        $this->assertSame(
            ['id', 'sku', 'quantity', 'unit_price', 'created_at', 'updated_at'],
            array_keys($schemas['OrderItem']['properties']),
        );
        $this->assertSame(
            ['$ref' => '#/components/schemas/OrderItem'],
            $registry->reference(OrderItem::class),
        );
        $this->assertSame(
            ['$ref' => '#/components/schemas/User'],
            $registry->reference(User::class),
        );
    }

    #[Test]
    public function itMergesOmitsAndOverridesFields(): void
    {
        $schemas = $this->registry()->schemas();
        $detailed = $schemas['DetailedUser'];

        $this->assertSame(
            ['id', 'name', 'email', 'created_at', 'updated_at', 'created_by', 'ip_address', 'full_name'],
            array_keys($detailed['properties']),
        );
        $this->assertArrayNotHasKey('remember_token', $detailed['properties']);
        $this->assertArrayNotHasKey('email_verified_at', $detailed['properties']);
        $this->assertSame(
            ['type' => 'string', 'description' => 'Güncellenmiş açıklama'],
            $detailed['properties']['email'],
        );
        $this->assertSame(
            ['type' => 'string', 'example' => '2025-05-01T12:00:00Z'],
            $detailed['properties']['created_at'],
        );
        $this->assertSame(['type' => 'string', 'example' => 'Ahmet Yılmaz'], $detailed['properties']['full_name']);
        $this->assertSame(
            ['created_at', 'created_by', 'ip_address', 'full_name', 'email'],
            $detailed['required'],
        );
    }

    #[Test]
    public function itPicksOnlySelectedFieldsFromMergedSchemas(): void
    {
        $picked = $this->registry()->schemas()['PickedUser'];

        $this->assertSame(['id', 'name', 'created_at'], array_keys($picked['properties']));
        $this->assertSame(['created_at'], $picked['required']);
    }

    #[Test]
    public function itBuildsAllOfCompositionsWithLocalFields(): void
    {
        $admin = $this->registry()->schemas()['AdminUser'];

        $this->assertArrayNotHasKey('properties', $admin);
        $this->assertCount(3, $admin['allOf']);
        $this->assertSame(['$ref' => '#/components/schemas/User'], $admin['allOf'][0]);
        $this->assertSame(['$ref' => '#/components/schemas/AuditMeta'], $admin['allOf'][1]);
        $this->assertSame('object', $admin['allOf'][2]['type']);
        $this->assertSame(
            [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'example' => ['users.manage', 'logs.view'],
            ],
            $admin['allOf'][2]['properties']['permissions'],
        );
        $this->assertSame(['permissions'], $admin['allOf'][2]['required']);
    }

    #[Test]
    public function itResolvesFormRequestReferencesOnDemand(): void
    {
        $registry = $this->registry();

        $this->assertSame(
            ['$ref' => '#/components/schemas/StoreUserRequest'],
            $registry->reference(StoreUserRequest::class),
        );
        $schema = $registry->schemas()['StoreUserRequest'];
        $this->assertArrayHasKey('name', $schema['properties']);
        $this->assertArrayHasKey('email', $schema['properties']);
    }
}
