<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Discovery;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionNamedType;
use stdClass;
use Throwable;
use Turker\LaravelApiSpecs\Attributes\AsyncApiChannel;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;

class EventDiscovery
{
    private const OBSERVER_METHODS = ['created', 'updated', 'deleted', 'restored', 'forceDeleted'];

    private readonly ClassFileScanner $scanner;

    public function __construct(
        private readonly DiscoveryReport $report,
        ?ClassFileScanner $scanner = null,
    ) {
        $this->scanner = $scanner ?? new ClassFileScanner();
    }

    /**
     * @param array<int|string, string> $directories
     * @return array<string, array<string, mixed>>
     */
    public function discover(array $directories, bool $autoDiscoveryEnabled = true): array
    {
        $channels = [];

        if ($autoDiscoveryEnabled) {
            $channels = $this->discoverAutoChannels($directories);
        }

        foreach ($this->discoverExplicitChannels($directories) as $channelId => $channel) {
            $channels[$channelId] = $this->mergeChannel($channels[$channelId] ?? null, $channel);
        }

        $totalChannels = count($channels);
        $this->report->addSuccess('asyncapi', "$totalChannels channel(s) discovered");

        return $channels;
    }

    /**
     * @param array<int|string, string> $directories
     * @return array<string, array<string, mixed>>
     */
    private function discoverAutoChannels(array $directories): array
    {
        /** @var list<array{file: string, class: class-string}> $entries */
        $entries = [];
        /** @var list<class-string> $discoveredClasses */
        $discoveredClasses = [];

        foreach ($directories as $directory) {
            foreach ($this->scanner->phpFiles($directory) as $file) {
                $className = $this->scanner->classFromFile($file);
                if ($className === null) {
                    continue;
                }

                $entries[] = ['file' => $file, 'class' => $className];
                $discoveredClasses[] = $className;
            }
        }

        $events = [];
        $observers = [];

        foreach ($entries as $entry) {
            $className = $entry['class'];
            $reflection = $this->reflectClassIfExists($className);
            if ($reflection === null) {
                $this->report->addWarning('asyncapi', "Could not analyze $className: reflection failed");
                continue;
            }

            $dirLower = strtolower(dirname($entry['file']));
            $shortName = $reflection->getShortName();

            if (
                $reflection->isSubclassOf(ShouldBroadcast::class)
                || (str_contains($dirLower, 'event') && !$this->isObserverClass($reflection))
                || (str_ends_with($shortName, 'Event') && !str_ends_with($shortName, 'Observer'))
            ) {
                $events[] = $this->analyzeEvent($reflection);
            }

            if ($this->isObserverClass($reflection) || str_contains($dirLower, 'observer')) {
                $observer = $this->analyzeObserver($reflection, $discoveredClasses);
                if ($observer !== null) {
                    $observers[] = $observer;
                }
            }
        }

        $channels = [];

        foreach ($events as $event) {
            $channelId = $event['channel_id'];
            $channels[$channelId] = [
                'address' => $event['address'],
                'action' => 'receive',
                'messages' => [
                    $event['message_id'] => [
                        'summary' => $event['summary'],
                        'payload' => $event['payload'],
                    ],
                ],
            ];
        }

        foreach ($observers as $observer) {
            foreach ($observer['events'] as $event) {
                $channelId = $observer['model_short'] . '.' . $event;
                $address = $observer['table'] . '.' . $event;
                $messageId = $observer['model_short'] . ucfirst($event);

                $channels[$channelId] = [
                    'address' => $address,
                    'action' => 'receive',
                    'messages' => [
                        $messageId => [
                            'summary' => "{$observer['model_short']} $event",
                            'payload' => $observer['schema']
                                ?? ['$ref' => '#/components/schemas/' . $observer['model_short']],
                        ],
                    ],
                ];
            }
        }

        return $channels;
    }

    /**
     * @param array<int|string, string> $directories
     * @return array<string, array<string, mixed>>
     */
    private function discoverExplicitChannels(array $directories): array
    {
        $channels = [];

        foreach ($directories as $directory) {
            foreach ($this->scanner->phpFiles($directory) as $file) {
                $className = $this->scanner->classFromFile($file);
                if ($className === null) {
                    continue;
                }

                try {
                    $reflection = $this->reflectClassIfExists($className);
                    if ($reflection === null) {
                        $this->report->addWarning('asyncapi', "Could not analyze $className: reflection failed");
                        continue;
                    }

                    $classAttributes = $reflection->getAttributes(
                        AsyncApiChannel::class,
                        ReflectionAttribute::IS_INSTANCEOF,
                    );
                    foreach ($classAttributes as $attribute) {
                        $this->addExplicitChannel($channels, $attribute->newInstance(), $reflection->getShortName());
                    }

                    foreach ($reflection->getMethods() as $method) {
                        $methodAttributes = $method->getAttributes(
                            AsyncApiChannel::class,
                            ReflectionAttribute::IS_INSTANCEOF,
                        );
                        foreach ($methodAttributes as $attribute) {
                            $this->addExplicitChannel($channels, $attribute->newInstance(), $method->getName());
                        }
                    }
                } catch (Throwable $e) {
                    $this->report->addWarning('asyncapi', "Could not analyze $className: {$e->getMessage()}");
                }
            }
        }

        return $channels;
    }

    /**
     * @param array<string, mixed>|null $existing
     * @param array<string, mixed> $incoming
     * @return array<string, mixed>
     */
    private function mergeChannel(?array $existing, array $incoming): array
    {
        if ($existing === null) {
            return $incoming;
        }

        $existingMessages = is_array($existing['messages'] ?? null) ? $existing['messages'] : [];
        $incomingMessages = is_array($incoming['messages'] ?? null) ? $incoming['messages'] : [];

        $merged = [
            'address' => $incoming['address'],
            'action' => $incoming['action'],
            'messages' => array_merge($existingMessages, $incomingMessages),
        ];

        $description = $incoming['description'] ?? $existing['description'] ?? null;
        if ($description !== null) {
            $merged['description'] = $description;
        }

        return $merged;
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @return array{
     *     channel_id: string,
     *     address: string,
     *     message_id: string,
     *     summary: string,
     *     payload: array<string, mixed>
     * }
     */
    private function analyzeEvent(ReflectionClass $reflection): array
    {
        $shortName = $reflection->getShortName();
        $constructor = $reflection->getConstructor();
        $payload = ['type' => 'object', 'properties' => new stdClass()];

        if ($constructor !== null) {
            $payloadProps = [];
            foreach ($constructor->getParameters() as $param) {
                $type = $param->getType();
                $typeName = $type instanceof ReflectionNamedType ? $type->getName() : 'string';
                $payloadProps[$param->getName()] = ['type' => $this->mapType($typeName)];
            }
            if ($payloadProps !== []) {
                $payload['properties'] = $payloadProps;
            }
        }

        $isBroadcast = $reflection->implementsInterface(ShouldBroadcast::class);

        $channelId = lcfirst($shortName);
        $address = $isBroadcast ? 'broadcast.' . $channelId : $channelId;

        $this->report->addSuccess('asyncapi', "Event: $shortName" . ($isBroadcast ? ' (broadcast)' : ''));

        return [
            'channel_id' => $channelId,
            'address' => $address,
            'message_id' => $channelId,
            'summary' => $shortName,
            'payload' => $payload,
        ];
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @param list<class-string> $discoveredClasses
     * @return array{
     *     model_short: string,
     *     table: string,
     *     events: list<string>,
     *     schema: array<string, string>|null
     * }|null
     */
    private function analyzeObserver(ReflectionClass $reflection, array $discoveredClasses): ?array
    {
        $events = [];

        foreach (self::OBSERVER_METHODS as $method) {
            if ($reflection->hasMethod($method)) {
                $events[] = $method;
            }
        }

        if ($events === []) {
            return null;
        }

        $shortName = $reflection->getShortName();
        $modelName = null;
        $table = Str::snake($shortName);

        if (str_ends_with($shortName, 'Observer')) {
            $stripped = substr($shortName, 0, -strlen('Observer'));
            if ($stripped !== '') {
                $modelName = $stripped;
                $table = Str::plural(Str::snake($modelName));
            }
        }

        $schema = null;
        if ($modelName !== null) {
            $modelClass = $this->resolveObserverModelClass($reflection, $modelName, $events, $discoveredClasses);
            if ($modelClass !== null) {
                $schema = ['$ref' => '#/components/schemas/' . class_basename($modelClass)];
            }
        }

        $this->report->addSuccess('asyncapi', "Observer: $shortName (" . implode(', ', $events) . ")");

        return [
            'model_short' => $modelName ?? $shortName,
            'table' => $table,
            'events' => $events,
            'schema' => $schema,
        ];
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @param list<string> $events
     * @param list<class-string> $discoveredClasses
     * @return class-string|null
     */
    private function resolveObserverModelClass(
        ReflectionClass $reflection,
        string $modelName,
        array $events,
        array $discoveredClasses,
    ): ?string {
        foreach ($discoveredClasses as $discoveredClass) {
            if (class_basename($discoveredClass) === $modelName && is_subclass_of($discoveredClass, Model::class)) {
                return $discoveredClass;
            }
        }

        foreach ($discoveredClasses as $discoveredClass) {
            if (class_basename($discoveredClass) === $modelName) {
                return $discoveredClass;
            }
        }

        foreach ($events as $eventMethod) {
            $params = $reflection->getMethod($eventMethod)->getParameters();
            $firstParam = $params[0] ?? null;
            $type = $firstParam?->getType();

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $typeName = $type->getName();
                if (class_exists($typeName) && is_subclass_of($typeName, Model::class)) {
                    return $typeName;
                }
            }
        }

        $fallbackClass = 'App\\Models\\' . $modelName;

        return class_exists($fallbackClass) ? $fallbackClass : null;
    }

    private function mapType(string $phpType): string
    {
        return match ($phpType) {
            'int' => 'integer',
            'float' => 'number',
            'bool' => 'boolean',
            'array' => 'array',
            default => 'string',
        };
    }

    /**
     * @param ReflectionClass<object> $reflection
     */
    private function isObserverClass(ReflectionClass $reflection): bool
    {
        $name = $reflection->getShortName();
        if (!str_ends_with($name, 'Observer')) {
            return false;
        }

        foreach (self::OBSERVER_METHODS as $method) {
            if ($reflection->hasMethod($method)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, array<string, mixed>> $channels
     */
    private function addExplicitChannel(array &$channels, AsyncApiChannel $attribute, string $defaultName): void
    {
        $channelId = $this->channelIdFromAddress($attribute->address, $defaultName);
        $messageId = $channelId . 'Message';

        $action = $this->normalizeAction($attribute->action, $defaultName);

        $message = [
            'summary' => $attribute->description ?? $defaultName,
            'payload' => $attribute->messageSchema !== null && $attribute->messageSchema !== ''
                ? ['$ref' => '#/components/schemas/' . $attribute->messageSchema]
                : ['type' => 'object', 'properties' => new stdClass()],
        ];

        $existingMessages = [];
        if (isset($channels[$channelId]['messages']) && is_array($channels[$channelId]['messages'])) {
            $existingMessages = $channels[$channelId]['messages'];
        }

        $channel = [
            'address' => $attribute->address,
            'action' => $action,
            'messages' => array_merge($existingMessages, [$messageId => $message]),
        ];

        if ($attribute->description !== null && $attribute->description !== '') {
            $channel['description'] = $attribute->description;
        }

        $channels[$channelId] = $channel;
    }

    private function normalizeAction(string $action, string $context): string
    {
        if (!in_array($action, ['send', 'receive'], true)) {
            $this->report->addWarning(
                'asyncapi',
                "Invalid AsyncApiChannel action '$action' on $context; defaulting to 'send'",
            );

            return 'send';
        }

        return $action;
    }

    private function channelIdFromAddress(string $address, string $defaultName): string
    {
        $sanitized = preg_replace('/[^a-zA-Z0-9]+/', ' ', $address);
        $parts = array_values(array_filter(preg_split('/\s+/', trim((string) $sanitized)) ?: []));
        if ($parts === []) {
            return lcfirst($defaultName);
        }

        $channelId = lcfirst(array_shift($parts));
        foreach ($parts as $part) {
            $channelId .= ucfirst($part);
        }

        return $channelId;
    }

    /**
     * @return ReflectionClass<object>|null
     */
    protected function reflectClassIfExists(string $className): ?ReflectionClass
    {
        if (!class_exists($className)) {
            return null;
        }

        return new ReflectionClass($className);
    }
}
