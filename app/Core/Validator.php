<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Small rule-based validator.
 *
 *   $v = Validator::make($_POST, ['name' => 'required|max:100', 'phone' => 'required|phone']);
 *   if ($v->fails()) back_with_errors($v->errors());
 *   $data = $v->validated();   // cleaned values (phones normalised, empty -> null)
 *
 * Rules: required, nullable, string, email, phone, upi, gstin, numeric, integer,
 *        date, min:n, max:n, in:a,b,c, same:field, before_or_today, pincode
 */
final class Validator
{
    private array $errors = [];
    private array $clean = [];

    private function __construct(private array $data, private array $rules, private array $labels)
    {
    }

    public static function make(array $data, array $rules, array $labels = []): self
    {
        $v = new self($data, $rules, $labels);
        $v->run();
        return $v;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function validated(): array
    {
        return $this->clean;
    }

    private function label(string $field): string
    {
        return $this->labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $rules = is_array($ruleString) ? $ruleString : explode('|', $ruleString);
            $value = $this->data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $empty = $value === null || $value === '' || $value === [];
            $isNumeric = in_array('numeric', $rules, true) || in_array('integer', $rules, true);
            $label = $this->label($field);
            \App\Services\Lang::name($label);

            if ($empty) {
                if (in_array('required', $rules, true)) {
                    $this->errors[$field] = "{$label} is required.";
                }
                $this->clean[$field] = null;
                continue;
            }
            if (is_array($value)) { // a list where one value is expected (tampered form)
                $this->errors[$field] = "Enter a valid {$label}.";
                $this->clean[$field] = null;
                continue;
            }

            foreach ($rules as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $error = null;

                switch ($name) {
                    case 'required':
                    case 'nullable':
                    case 'string':
                        break;
                    case 'email':
                        $value = strtolower((string) $value);
                        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                            $error = 'Enter a valid email address.';
                        }
                        break;
                    case 'phone':
                        $p = normalize_phone((string) $value);
                        $p === null ? $error = 'Enter a valid 10-digit mobile number.' : $value = $p;
                        break;
                    case 'upi':
                        $value = strtolower(str_replace(' ', '', (string) $value));
                        if (!preg_match('/^[a-z0-9.\-_]{2,256}@[a-z][a-z0-9]{1,63}$/', $value)) {
                            $error = 'Enter a valid UPI ID, like yourgym@ybl or 9876543210@paytm.';
                        }
                        break;
                    case 'gstin':
                        $value = strtoupper((string) $value);
                        if (!preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $value)) {
                            $error = 'Enter a valid 15-character GSTIN.';
                        }
                        break;
                    case 'pincode':
                        if (!preg_match('/^[1-9]\d{5}$/', (string) $value)) {
                            $error = 'Enter a valid 6-digit PIN code.';
                        }
                        break;
                    case 'numeric':
                        if (!is_numeric($value)) {
                            $error = "{$label} must be a number.";
                        } else {
                            $value = round((float) $value, 2);
                        }
                        break;
                    case 'integer':
                        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                            $error = "{$label} must be a whole number.";
                        } else {
                            $value = (int) $value;
                        }
                        break;
                    case 'date':
                        $d = \DateTime::createFromFormat('!Y-m-d', (string) $value);
                        // the database accepts 1900–2100; anything else is a typo
                        if (!$d || $d->format('Y-m-d') !== $value || $value < '1900-01-01' || $value > '2100-12-31') {
                            $error = 'Enter a valid date.';
                        }
                        break;
                    case 'before_or_today':
                        if (is_string($value) && $value > today()) {
                            $error = "{$label} can’t be in the future.";
                        }
                        break;
                    case 'min':
                        if ($isNumeric ? (float) $value < (float) $param : mb_strlen((string) $value) < (int) $param) {
                            $error = $isNumeric ? "{$label} must be at least {$param}." : "{$label} must be at least {$param} characters.";
                        }
                        break;
                    case 'max':
                        if ($isNumeric ? (float) $value > (float) $param : mb_strlen((string) $value) > (int) $param) {
                            $error = $isNumeric ? "{$label} can’t be more than {$param}." : "{$label} can’t be longer than {$param} characters.";
                        }
                        break;
                    case 'in':
                        if (!in_array((string) $value, explode(',', (string) $param), true)) {
                            $error = "Choose a valid {$label}.";
                        }
                        break;
                    case 'same':
                        if ($value !== ($this->data[$param] ?? null)) {
                            $error = "{$label} doesn’t match.";
                        }
                        break;
                    default:
                        throw new \LogicException("Unknown validation rule {$name}");
                }

                if ($error !== null) {
                    $this->errors[$field] = $error;
                    break;
                }
            }
            $this->clean[$field] = $value;
        }
    }
}
