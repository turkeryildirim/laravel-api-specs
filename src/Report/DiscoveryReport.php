<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Report;

class DiscoveryReport
{
    /** @var list<array{type: 'success'|'warning'|'error', category: string, message: string}> */
    private array $items = [];

    public function addSuccess(string $category, string $message): self
    {
        $this->items[] = ['type' => 'success', 'category' => $category, 'message' => $message];
        return $this;
    }

    public function addWarning(string $category, string $message): self
    {
        $this->items[] = ['type' => 'warning', 'category' => $category, 'message' => $message];
        return $this;
    }

    public function addError(string $category, string $message): self
    {
        $this->items[] = ['type' => 'error', 'category' => $category, 'message' => $message];
        return $this;
    }

    /**
     * @return list<array{type: 'success'|'warning'|'error', category: string, message: string}>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * @return list<array{type: 'success'|'warning'|'error', category: string, message: string}>
     */
    public function getSuccesses(): array
    {
        return array_values(array_filter($this->items, static fn (array $i): bool => $i['type'] === 'success'));
    }

    /**
     * @return list<array{type: 'success'|'warning'|'error', category: string, message: string}>
     */
    public function getWarnings(): array
    {
        return array_values(array_filter($this->items, static fn (array $i): bool => $i['type'] === 'warning'));
    }

    /**
     * @return list<array{type: 'success'|'warning'|'error', category: string, message: string}>
     */
    public function getErrors(): array
    {
        return array_values(array_filter($this->items, static fn (array $i): bool => $i['type'] === 'error'));
    }

    public function hasIssues(): bool
    {
        return count($this->getWarnings()) > 0 || count($this->getErrors()) > 0;
    }

    public function render(): string
    {
        $lines = [PHP_EOL . '<fg=cyan>═══ Discovery Report ═══</>' . PHP_EOL];

        $successes = $this->getSuccesses();
        $warnings = $this->getWarnings();
        $errors = $this->getErrors();

        foreach ($successes as $item) {
            $lines[] = "<fg=green>✓</> [{$item['category']}] {$item['message']}";
        }

        foreach ($warnings as $item) {
            $lines[] = "<fg=yellow>⚠</> [{$item['category']}] {$item['message']}";
        }

        foreach ($errors as $item) {
            $lines[] = "<fg=red>✗</> [{$item['category']}] {$item['message']}";
        }

        if ($this->hasIssues()) {
            $lines[] = PHP_EOL
                . '<fg=yellow>Tip: Add FormRequests, JsonResource return types, or use attributes to fill gaps.</>';
        } else {
            $lines[] = PHP_EOL . '<fg=green>All fields discovered successfully!</>';
        }

        $lines[] = PHP_EOL;

        return implode(PHP_EOL, $lines);
    }
}
