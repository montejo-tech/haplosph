<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;

/**
 * Server-side validation. Rules: required, string, email, min:n, max:n, in:a,b,c.
 * Checks stop at the first failing rule for each field.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, array<int, string>> $rules
     */
    private function __construct(private array $data, private array $rules)
    {
        $this->validate();
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, array<int, string>> $rules
     */
    public static function make(array $data, array $rules): self
    {
        return new self($data, $rules);
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string, string> Field name => message. */
    public function errors(): array
    {
        return $this->errors;
    }

    private function validate(): void
    {
        foreach ($this->rules as $field => $ruleSet) {
            $value = $this->data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }

            foreach ($ruleSet as $rule) {
                [$name, $argument] = array_pad(explode(':', $rule, 2), 2, null);
                $error = match ($name) {
                    'required' => ($value === null || $value === '' || $value === []) ? 'This field is required.' : null,
                    'string' => ($value !== null && !is_string($value)) ? 'Use plain text for this field.' : null,
                    'email' => ($value !== null && $value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) ? 'Enter a valid email address.' : null,
                    'max' => ($value !== null && mb_strlen((string) $value) > (int) $argument) ? "Use at most {$argument} characters." : null,
                    'min' => ($value !== null && $value !== '' && mb_strlen((string) $value) < (int) $argument) ? "Use at least {$argument} characters." : null,
                    'in' => ($value !== null && $value !== '' && !in_array((string) $value, explode(',', (string) $argument), true)) ? 'Choose one of the listed options.' : null,
                    default => throw new InvalidArgumentException("Unknown validation rule [{$name}]."),
                };

                if ($error !== null) {
                    $this->errors[$field] = $error;
                    break;
                }
            }
        }
    }
}
