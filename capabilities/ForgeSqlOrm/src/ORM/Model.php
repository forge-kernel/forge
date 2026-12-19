<?php
declare(strict_types=1);

namespace Capability\ForgeSqlOrm\ORM;

use Capability\ForgeSqlOrm\ORM\Attributes\Hidden;
use Capability\ForgeSqlOrm\ORM\Values\Cast;
use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Forge\Core\Helpers\UUID;
use JsonException;
use ReflectionNamedType;
use RuntimeException;
use function Capability\ForgeSqlOrm\ORM\Values\cast;
use Capability\ForgeSqlOrm\ORM\Attributes\Column;
use Capability\ForgeSqlOrm\ORM\Attributes\ProtectedFields;
use Capability\ForgeSqlOrm\ORM\Attributes\Table;
use Capability\ForgeSqlOrm\Dto\BaseDto;
use JsonSerializable;
use LogicException;
use ReflectionClass;
use ReflectionException;
use ReflectionProperty;

abstract class Model implements JsonSerializable
{
    use CanLoadRelations;

    protected const string CONNECTION = 'default';
    protected const string SOFT_DELETE_COLUMN = 'deleted_at';

    private static array $reflections = [];

    private static array $tables = [];

    private static array $primaryProperties = [];

    private static ?array $softDeleteColumnCache = null;

    private static array $protectedFields = [];

    private static array $columnProperties = [];

    private bool $exists = false;

    private array $original = [];

    final public static function fromRow(array $row): static
    {
        $instance = new static;
        $instance->exists = true;
        $instance->original = $row;

        foreach (static::columnProperties() as $p) {
            $name = $p->getName();

            if ($p->getAttributes(Hidden::class) !== []) {
                $p->setValue($instance, null);
                continue;
            }

            if (!array_key_exists($name, $row))
                continue;
            if (!property_exists($instance, $name))
                continue;

            $reflectionType = $p->getType();

            $targetType = ($reflectionType instanceof ReflectionNamedType && !$reflectionType->isBuiltin())
                ? $reflectionType->getName()
                : null;

            $colAttr = $p->getAttributes(Column::class)[0]->newInstance();
            $value = $colAttr->cast
                ? cast($row[$name], $colAttr->cast, $targetType)
                : $row[$name];

            $p->setValue($instance, $value);
        }

        return $instance;
    }

    /**
     * @return ReflectionProperty[]
     */
    private static function columnProperties(): array
    {
        if (!isset(self::$columnProperties[static::class])) {
            self::$columnProperties[static::class] = [];
            foreach (static::reflection()->getProperties() as $p) {
                if ($p->getAttributes(Column::class)[0] ?? null) {
                    self::$columnProperties[static::class][] = $p;
                }
            }
        }
        return self::$columnProperties[static::class];
    }

    final protected static function reflection(): ReflectionClass
    {
        return self::$reflections[static::class] ??= new ReflectionClass(static::class);
    }

    final public static function query(): ModelQuery
    {
        return new ModelQuery(static::class);
    }

    final public static function orderBy(string $column, string $direction = 'ASC'): ModelQuery
    {
        return static::query()->orderBy($column, $direction);
    }

    final public static function latest(?string $column = 'created_at'): ModelQuery
    {
        return static::query()->latest($column);
    }

    final public static function oldest(?string $column = 'created_at'): ModelQuery
    {
        return static::query()->oldest($column);
    }

    /**
     * Paginate model results with easy syntax
     *
     * @param int $page Page number (default: 1)
     * @param int $perPage Items per page (default: 15)
     * @param string $column Sort column (default: 'created_at')
     * @param string $direction Sort direction (default: 'ASC')
     * @param string $search Search term (optional)
     * @param array $options Additional options (filters, searchFields, baseUrl, queryParams)
     * @return Paginator
     */
    final public static function paginate(
        int $page = 1,
        int $perPage = 15,
        string $column = 'created_at',
        string $direction = 'ASC',
        string $search = '',
        array $options = []
    ): Paginator {
        $options = array_merge($options, [
            'column' => $column,
            'sort' => $column,
            'direction' => $direction,
            'search' => $search,
        ]);

        return static::query()->paginate($perPage, $page, $options);
    }

    final public static function table(): string
    {
        return self::$tables[static::class] ??= static::reflection()
            ->getAttributes(Table::class)[0]
                ?->newInstance()
                ?->name ?? throw new LogicException('#[Table] missing on ' . static::class);
    }

    final public function save(): bool
    {
        return $this->exists ? $this->update() : $this->insert();
    }

    /**
     * Format a DateTimeImmutable for persistence as a naive Y-m-d H:i:s
     * string expressed in UTC, regardless of the process's date.timezone
     * (which may legitimately be configured to the deployment's display
     * timezone — see Bootstrap::initTimezone). This is the counterpart to
     * the UTC-aware parse performed by {@see \Capability\ForgeSqlOrm\ORM\Values\cast()}
     * for Cast::DATETIME/DATE/TIMESTAMP, so a value written by one worker
     * always reads back identical in another.
     */
    private static function formatForDatabase(DateTimeImmutable $dt): string
    {
        $utc = new DateTimeZone('UTC');
        return ($dt->getTimezone()?->getName() === 'UTC' ? $dt : $dt->setTimezone($utc))
            ->format('Y-m-d H:i:s');
    }

    private function update(): bool
    {
        $dirty = $this->dirty();

        if ($dirty === []) {
            return true;
        }

        if (property_exists($this, 'updated_at')) {
            $updatedAtColumn = 'updated_at';
            $currentTime = new DateTimeImmutable();

            $this->{$updatedAtColumn} = $currentTime;

            $dirty[$updatedAtColumn] = self::formatForDatabase($currentTime);
        }

        $pk = static::primaryProperty()->getName();
        $result = static::query()->id($this->{$pk})->update($dirty) > 0;

        if ($result) {
            $this->original = array_merge($this->original, $dirty);
        }

        return $result;
    }

    /**
     * @throws JsonException
     */
    private function dirty(): array
    {
        $dirty = [];
        foreach (static::columnProperties() as $p) {
            $name = $p->getName();

            if (!$p->isInitialized($this)) {
                continue;
            }

            $curr = $p->getValue($this);
            $prev = $this->original[$name] ?? null;

            if ($curr instanceof DateTimeImmutable) {
                $prevDate = $prev instanceof DateTimeImmutable
                    ? $prev
                    : (is_string($prev)
                        ? DateTimeImmutable::createFromFormat(
                            'Y-m-d H:i:s',
                            $prev,
                            new DateTimeZone('UTC'),
                        )
                        : null);
                if ($prevDate !== null && $curr == $prevDate) {
                    continue;
                }
            } elseif ($curr === $prev) {
                continue;
            }
            /** @var Column $col */
            $col = $p->getAttributes(Column::class)[0]->newInstance();
            $value = $curr;

            if ($curr instanceof BackedEnum) {
                $value = $curr->value;
            } elseif ($col->cast === Cast::JSON) {
                if ($curr instanceof BaseDto) {
                    $value = json_encode($curr->toArray(), JSON_THROW_ON_ERROR);
                } elseif (is_string($curr)) {
                    $value = $curr;
                } else {
                    $value = json_encode($curr, JSON_THROW_ON_ERROR);
                }
            } elseif ($curr instanceof DateTimeImmutable) {
                $value = self::formatForDatabase($curr);
            } elseif ($col->cast === Cast::BOOL && is_bool($curr)) {
                $value = (int) $curr;
            }

            $dirty[$name] = $value;
        }
        return $dirty;
    }

    public static final function primaryProperty(): ReflectionProperty
    {
        if (!isset(self::$primaryProperties[static::class])) {
            foreach (static::reflection()->getProperties() as $p) {
                if ($p->getAttributes(Column::class)[0]?->newInstance()->primary) {
                    self::$primaryProperties[static::class] = $p;
                    break;
                }
            }
            if (!isset(self::$primaryProperties[static::class])) {
                throw new LogicException('No primary column found on ' . static::class);
            }
        }
        return self::$primaryProperties[static::class];
    }

    private function insert(): bool
    {
        $data = $this->dirty();
        $pk = static::primaryProperty();
        $pkName = $pk->getName();

        if (self::isUuidPrimaryKey($pk) && empty($this->{$pkName})) {
            try {
                $newId = UUID::generate('uuid', ['version' => 4]);
            } catch (Exception $e) {
                throw new RuntimeException("Failed to generate UUID: " . $e->getMessage());
            }

            $this->{$pkName} = $newId;
            $data[$pkName] = $newId;
        } elseif (!self::isUuidPrimaryKey($pk) && isset($data[$pkName]) && empty($data[$pkName])) {
            unset($data[$pkName]);
        }

        if (property_exists($this, 'created_at')) {
            $currentTime = new \DateTimeImmutable();
            $this->created_at = $currentTime;
            $data['created_at'] = self::formatForDatabase($currentTime);
        }

        $success = static::query()->insert($data);

        if ($success === false) {
            return false;
        }

        if (is_int($success) && $success > 0) {
            if (!self::isUuidPrimaryKey($pk)) {
                $this->{$pkName} = $success;
            }
            $this->exists = true;
            $this->original = $data + [$pkName => $this->{$pkName}];
            return true;
        }

        if ($this->{$pkName} !== null) {
            $this->exists = true;
            $this->original = $data + [$pkName => $this->{$pkName}];
            return true;
        }

        return false;
    }

    private static function isUuidPrimaryKey(ReflectionProperty $pk): bool
    {
        $type = $pk->getType();
        return $type instanceof ReflectionNamedType && $type->getName() === 'string';
    }

    /**
     * @throws ReflectionException
     */
    final public function delete(): int
    {
        $pk = static::primaryProperty()->getName();
        $id = $this->{$pk};

        if ($id === null) {
            return 0;
        }

        $soft = static::softDeleteColumn() !== null;

        return $soft
            ? static::query()->id($id)->softDelete()
            : static::query()->id($id)->forceDelete();
    }

    /**
     * @throws ReflectionException
     */
    public static final function softDeleteColumn(): ?string
    {
        if (array_key_exists(static::class, self::$softDeleteColumnCache ??= [])) {
            return self::$softDeleteColumnCache[static::class];
        }

        if (self::reflection()->hasProperty(self::SOFT_DELETE_COLUMN)) {
            return self::$softDeleteColumnCache[static::class] =
                self::reflection()->getProperty(self::SOFT_DELETE_COLUMN)->getName();
        }

        return self::$softDeleteColumnCache[static::class] = null;
    }

    public function __get(string $name): mixed
    {
        if (array_key_exists($name, $this->relations)) {
            return $this->relations[$name];
        }

        if (property_exists($this, $name)) {
            return $this->$name;
        }

        trigger_error('Undefined property: ' . static::class . '::$' . $name);
        return null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->relations[$name]) || isset($this->$name);
    }

    public function setRelation(string $name, mixed $value): void
    {
        $this->relations[$name] = $value;
    }

    private static function protectedFields(): array
    {
        if (!isset(self::$protectedFields[static::class])) {
            $attributes = static::reflection()->getAttributes(ProtectedFields::class);
            self::$protectedFields[static::class] = $attributes !== []
                ? $attributes[0]->newInstance()->fields
                : [];
        }
        return self::$protectedFields[static::class];
    }

    public function toArray(): array
    {
        $out = [];
        $protected = static::protectedFields();
        foreach (self::reflection()->getProperties(ReflectionProperty::IS_PUBLIC) as $p) {
            if ($p->isStatic())
                continue;
            $name = $p->getName();
            if (in_array($name, $protected, true)) {
                continue;
            }
            $value = $p->getValue($this);

            if ($value instanceof BaseDto) {
                $out[$name] = $value->toArray();
            } elseif ($value instanceof DateTimeImmutable) {
                $out[$name] = self::formatForDatabase($value);
            } elseif (is_array($value)) {
                $out[$name] = $this->arrayToArray($value);
            } else {
                $out[$name] = $value;
            }
        }
        return $out;
    }

    private function arrayToArray(array $value): array
    {
        $result = [];
        foreach ($value as $key => $item) {
            if ($item instanceof BaseDto) {
                $result[$key] = $item->toArray();
            } elseif ($item instanceof DateTimeImmutable) {
                $result[$key] = self::formatForDatabase($item);
            } elseif (is_array($item)) {
                $result[$key] = $this->arrayToArray($item);
            } else {
                $result[$key] = $item;
            }
        }
        return $result;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
