<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Report;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;

#[CoversClass(DiscoveryReport::class)]
final class DiscoveryReportTest extends TestCase
{
    #[Test]
    public function testStartsEmptyWithNoItemsAndNoIssues(): void
    {
        $report = new DiscoveryReport();

        $this->assertSame([], $report->getItems());
        $this->assertSame([], $report->getSuccesses());
        $this->assertSame([], $report->getWarnings());
        $this->assertSame([], $report->getErrors());
        $this->assertFalse($report->hasIssues());
    }

    #[Test]
    public function testReturnsSelfForFluentChaining(): void
    {
        $report = new DiscoveryReport();

        $this->assertSame($report, $report->addSuccess('Routes', 'Discovered 3 routes'));
        $this->assertSame($report, $report->addWarning('Schema', 'Missing return type'));
        $this->assertSame($report, $report->addError('Controller', 'Class not found'));
    }

    #[Test]
    public function testStoresAndFiltersItemsPreservingSequentialListIndices(): void
    {
        $report = (new DiscoveryReport())
            ->addWarning('Schema', 'No rules found')
            ->addSuccess('Routes', 'Found GET /users')
            ->addError('Parser', 'Syntax error')
            ->addSuccess('Models', 'Parsed User');

        $this->assertSame([
            ['type' => 'warning', 'category' => 'Schema', 'message' => 'No rules found'],
            ['type' => 'success', 'category' => 'Routes', 'message' => 'Found GET /users'],
            ['type' => 'error', 'category' => 'Parser', 'message' => 'Syntax error'],
            ['type' => 'success', 'category' => 'Models', 'message' => 'Parsed User'],
        ], $report->getItems());

        $this->assertSame([
            ['type' => 'success', 'category' => 'Routes', 'message' => 'Found GET /users'],
            ['type' => 'success', 'category' => 'Models', 'message' => 'Parsed User'],
        ], $report->getSuccesses());

        $this->assertSame([
            ['type' => 'warning', 'category' => 'Schema', 'message' => 'No rules found'],
        ], $report->getWarnings());

        $this->assertSame([
            ['type' => 'error', 'category' => 'Parser', 'message' => 'Syntax error'],
        ], $report->getErrors());
    }

    #[Test]
    public function testReportsNoIssuesWhenOnlySuccessesExist(): void
    {
        $report = (new DiscoveryReport())
            ->addSuccess('Routes', 'Found 5 routes');

        $this->assertFalse($report->hasIssues());
    }

    #[Test]
    public function testReportsIssuesWhenAWarningExists(): void
    {
        $report = (new DiscoveryReport())
            ->addSuccess('Routes', 'Found 5 routes')
            ->addWarning('FormRequest', 'Could not resolve rules');

        $this->assertTrue($report->hasIssues());
    }

    #[Test]
    public function testReportsIssuesWhenAnErrorExists(): void
    {
        $report = (new DiscoveryReport())
            ->addError('Controller', 'Unresolvable action');

        $this->assertTrue($report->hasIssues());
    }

    #[Test]
    public function testRendersCleanOutputForEmptyReport(): void
    {
        $report = new DiscoveryReport();

        $expected = implode(PHP_EOL, [
            PHP_EOL . '<fg=cyan>═══ Discovery Report ═══</>' . PHP_EOL,
            PHP_EOL . '<fg=green>All fields discovered successfully!</>',
            PHP_EOL,
        ]);

        $this->assertSame($expected, $report->render());
    }

    #[Test]
    public function testRendersCleanOutputWhenOnlySuccessesArePresent(): void
    {
        $report = (new DiscoveryReport())
            ->addSuccess('Routes', 'Discovered 2 endpoints')
            ->addSuccess('Resources', 'Parsed UserResource');

        $expected = implode(PHP_EOL, [
            PHP_EOL . '<fg=cyan>═══ Discovery Report ═══</>' . PHP_EOL,
            '<fg=green>✓</> [Routes] Discovered 2 endpoints',
            '<fg=green>✓</> [Resources] Parsed UserResource',
            PHP_EOL . '<fg=green>All fields discovered successfully!</>',
            PHP_EOL,
        ]);

        $this->assertSame($expected, $report->render());
    }

    #[Test]
    public function testRendersGroupedItemsAndTipWhenWarningsOrErrorsExist(): void
    {
        $report = (new DiscoveryReport())
            ->addError('Parser', 'Failed to parse OrderController')
            ->addWarning('Response', 'Missing resource return type')
            ->addSuccess('Routes', 'Discovered 4 routes');

        $expected = implode(PHP_EOL, [
            PHP_EOL . '<fg=cyan>═══ Discovery Report ═══</>' . PHP_EOL,
            '<fg=green>✓</> [Routes] Discovered 4 routes',
            '<fg=yellow>⚠</> [Response] Missing resource return type',
            '<fg=red>✗</> [Parser] Failed to parse OrderController',
            PHP_EOL . '<fg=yellow>Tip: Add FormRequests, JsonResource return types, or use attributes to fill gaps.</>',
            PHP_EOL,
        ]);

        $this->assertSame($expected, $report->render());
    }
}
