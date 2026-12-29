<?php
/**
 * Small server-side validator.
 *
 * Usage:
 *   $v = new Validator($_POST);
 *   $v->required('fullname', 'Full name')->max('fullname', 150)
 *     ->email('email')->password('password');
 *   if ($v->fails()) { $errors = $v->errors(); }
 *
 * Client-side checks (HTML required/pattern attributes) are only for
 * convenience; this class is the authoritative check.
 */
final class Validator
{
    private array $data;
    private array $errors = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function value(string $field): string
    {
        $v = $this->data[$field] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    private function add(string $field, string $message): self
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function required(string $field, string $label): self
    {
        if ($this->value($field) === '') {
            $this->add($field, "$label is required.");
        }
        return $this;
    }

    public function max(string $field, int $length, string $label = 'This field'): self
    {
        if (mb_strlen($this->value($field)) > $length) {
            $this->add($field, "$label must be at most $length characters.");
        }
        return $this;
    }

    public function email(string $field, string $label = 'Email address'): self
    {
        $v = $this->value($field);
        if ($v !== '' && (!filter_var($v, FILTER_VALIDATE_EMAIL) || mb_strlen($v) > 190)) {
            $this->add($field, "$label is not a valid email address.");
        }
        return $this;
    }

    /** Sri Lankan / international phone numbers: 9-15 digits, optional leading +. */
    public function phone(string $field, string $label = 'Phone number'): self
    {
        $v = preg_replace('/[\s\-()]/', '', $this->value($field));
        if ($v !== '' && !preg_match('/^\+?\d{9,15}$/', $v)) {
            $this->add($field, "$label must contain 9 to 15 digits.");
        }
        return $this;
    }

    /** Sri Lankan NIC: old format 9 digits + V/X, or new format 12 digits. */
    public function nic(string $field, string $label = 'NIC number'): self
    {
        $v = strtoupper($this->value($field));
        if ($v !== '' && !preg_match('/^(\d{9}[VX]|\d{12})$/', $v)) {
            $this->add($field, "$label must be 9 digits followed by V/X, or 12 digits.");
        }
        return $this;
    }

    public function date(string $field, string $label = 'Date'): self
    {
        $v = $this->value($field);
        if ($v !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $v);
            if (!$d || $d->format('Y-m-d') !== $v) {
                $this->add($field, "$label is not a valid date.");
            }
        }
        return $this;
    }

    public function time(string $field, string $label = 'Time'): self
    {
        $v = $this->value($field);
        if ($v !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $v)) {
            $this->add($field, "$label is not a valid time.");
        }
        return $this;
    }

    public function in(string $field, array $allowed, string $label = 'Selected value'): self
    {
        $v = $this->value($field);
        if ($v !== '' && !in_array($v, $allowed, true)) {
            $this->add($field, "$label is not a valid option.");
        }
        return $this;
    }

    public function numeric(string $field, string $label, float $min = 0, ?float $max = null): self
    {
        $v = $this->value($field);
        if ($v !== '') {
            if (!is_numeric($v) || (float) $v < $min || ($max !== null && (float) $v > $max)) {
                $range = $max === null ? "at least $min" : "between $min and $max";
                $this->add($field, "$label must be a number $range.");
            }
        }
        return $this;
    }

    public function password(string $field, string $label = 'Password'): self
    {
        foreach (self::passwordProblems($this->data[$field] ?? '') as $problem) {
            $this->add($field, "$label $problem");
        }
        return $this;
    }

    public function matches(string $field, string $other, string $message): self
    {
        if (($this->data[$field] ?? '') !== ($this->data[$other] ?? '')) {
            $this->add($field, $message);
        }
        return $this;
    }

    /** Add a custom rule result: $v->check($ok, 'field', 'message'). */
    public function check(bool $ok, string $field, string $message): self
    {
        if (!$ok) {
            $this->add($field, $message);
        }
        return $this;
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function first(): ?string
    {
        return $this->errors ? reset($this->errors) : null;
    }

    /**
     * Password policy: minimum length, upper case, lower case and a digit.
     * Returns a list of human-readable problems (empty list = strong enough).
     */
    public static function passwordProblems($password): array
    {
        $password = is_string($password) ? $password : '';
        $min = (int) config('password.min_length', 8);
        $problems = [];
        if (strlen($password) < $min) {
            $problems[] = "must be at least $min characters long.";
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $problems[] = 'must contain an upper-case letter.';
        }
        if (!preg_match('/[a-z]/', $password)) {
            $problems[] = 'must contain a lower-case letter.';
        }
        if (!preg_match('/\d/', $password)) {
            $problems[] = 'must contain a number.';
        }
        return $problems;
    }
}
