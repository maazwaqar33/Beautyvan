<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

final readonly class Input
{
    /** @param array<string, mixed> $values */
    public function __construct(private array $values)
    {
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    public function text(string $field, int $max, bool $optional = false): ?string
    {
        $raw = $this->values[$field] ?? null;
        if ($optional && ($raw === null || $raw === '')) {
            return null;
        }
        $value = is_string($raw) ? trim($raw) : '';
        if ($value === '' || mb_strlen($value) > $max || preg_match('/[\x00-\x1F\x7F]/u', $value) !== 0) {
            throw new OperationalError('invalid_input', 'Kontrollera fältet ' . $field . '.');
        }

        return $value;
    }

    public function requiredText(string $field, int $max): string
    {
        return $this->text($field, $max) ?? throw new OperationalError('invalid_input', 'Fältet saknas.');
    }

    public function number(string $field, int $min, int $max, bool $optional = false): ?int
    {
        $value = $this->values[$field] ?? null;
        if ($optional && $value === null) {
            return null;
        }
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new OperationalError('invalid_input', 'Kontrollera fältet ' . $field . '.');
        }

        return $value;
    }

    public function integer(string $field, int $min, int $max): int
    {
        return $this->number($field, $min, $max) ?? throw new OperationalError('invalid_input', 'Fältet saknas.');
    }

    public function id(string $field, bool $optional = false): ?int
    {
        return $this->number($field, 1, 2147483647, $optional);
    }

    public function boolean(string $field): bool
    {
        $value = $this->values[$field] ?? null;
        if (!is_bool($value)) {
            throw new OperationalError('invalid_input', 'Kontrollera fältet ' . $field . '.');
        }

        return $value;
    }

    /** @param list<string> $options */
    public function choice(string $field, array $options): string
    {
        $value = $this->requiredText($field, 48);
        if (!in_array($value, $options, true)) {
            throw new OperationalError('invalid_input', 'Välj ett giltigt alternativ för ' . $field . '.');
        }

        return $value;
    }

    public function coordinate(string $field, int $limit): float
    {
        $value = $this->values[$field] ?? null;
        if ((!is_int($value) && !is_float($value)) || !is_finite($value) || abs($value) > $limit) {
            throw new OperationalError('invalid_input', 'Koordinaten ' . $field . ' är ogiltig.');
        }

        return round($value, 6);
    }

    /** @return list<int> */
    public function integers(string $field, int $min, int $max, int $count): array
    {
        $values = $this->list($field, $count);
        $result = [];
        foreach ($values as $value) {
            if (!is_int($value) || $value < $min || $value > $max || in_array($value, $result, true)) {
                throw new OperationalError('invalid_input', 'Listan ' . $field . ' innehåller ett ogiltigt värde.');
            }
            $result[] = $value;
        }
        return $result;
    }

    /** @return list<mixed> */
    public function list(string $field, int $count): array
    {
        $value = $this->values[$field] ?? null;
        if (!is_array($value) || !array_is_list($value) || count($value) > $count) {
            throw new OperationalError('invalid_input', 'Kontrollera listan ' . $field . '.');
        }
        return $value;
    }

    /** @param list<string> $fields */
    public function only(array $fields): void
    {
        if (array_diff(array_keys($this->values), $fields) !== []) {
            throw new OperationalError('invalid_input', 'Begäran innehåller okända fält.');
        }
    }

    /** @param list<string> $fields */
    public function object(string $field, array $fields): self
    {
        $raw = $this->values[$field] ?? null;
        if (!$raw instanceof \stdClass) {
            throw new OperationalError('invalid_input', 'Fyll i ' . $field . '.');
        }
        $input = new self(get_object_vars($raw));
        $input->only($fields);
        return $input;
    }
}
