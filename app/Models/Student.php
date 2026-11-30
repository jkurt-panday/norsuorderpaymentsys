<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property-read string $full_name
 */
class Student extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<Student>> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'student_number',
        'email',
        'last_name',
        'first_name',
        'middle_name',
        'contact_num',
    ];

    protected static function booted(): void
    {
        static::saving(function (Student $student): void {
            $student->first_name = self::normalizeNamePart($student->first_name);
            $student->last_name = self::normalizeNamePart($student->last_name);
            $student->middle_name = self::normalizeMiddleInitial($student->middle_name);
        });
    }

    /**
     * Find a canonical student by student number or normalized name, then create it.
     * Name fields are stored in uppercase so display/search values stay consistent.
     *
     * @param array<string, mixed> $attributes
     */
    public static function canonicalFirstOrCreate(array $attributes): self
    {
        $attributes = self::canonicalAttributes($attributes);
        $studentNumber = $attributes['student_number'] ?? null;

        $studentByNumber = filled($studentNumber)
            ? self::query()->where('student_number', $studentNumber)->first()
            : null;

        $studentByName = null;
        if ($attributes['first_name'] !== '' && $attributes['last_name'] !== '') {
            $studentByName = self::query()
                ->whereRaw('LOWER(first_name) = ?', [strtolower($attributes['first_name'])])
                ->whereRaw('LOWER(last_name) = ?', [strtolower($attributes['last_name'])])
                ->get()
                ->filter(fn (self $candidate): bool => self::sameMiddleName(
                    $candidate->middle_name,
                    $attributes['middle_name'] ?? null,
                ))
                ->sortBy(fn (self $candidate): int => filled($candidate->student_number) ? 1 : 0)
                ->first();
        }

        // A legacy name-only row is the canonical profile when it is the only
        // exact name match. Backfill its number/contact data instead of keeping
        // a newer duplicate created from the submitted student number.
        if ($studentByName !== null && blank($studentByName->student_number)) {
            return self::backfillMissingProfileFields($studentByName, $attributes);
        }

        // A number match is authoritative when no legacy name-only profile exists.
        if ($studentByNumber !== null) {
            return self::backfillMissingProfileFields($studentByNumber, $attributes);
        }

        if ($studentByName !== null) {
            return self::backfillMissingProfileFields($studentByName, $attributes);
        }

        return self::query()->create($attributes);
    }

    /**
     * Fill only missing contact/profile fields on an existing canonical record.
     * Existing values are intentionally never overwritten by a later submission.
     *
     * @param array<string, mixed> $attributes
     */
    private static function backfillMissingProfileFields(self $student, array $attributes): self
    {
        $updates = [];
        foreach (['student_number', 'email', 'contact_num', 'first_name', 'middle_name', 'last_name'] as $field) {
            if (blank($student->{$field}) && filled($attributes[$field] ?? null)) {
                $updates[$field] = $attributes[$field];
            }
        }

        if ($updates !== []) {
            $student->fill($updates);
            $student->save();
        }

        return $student;
    }

    /** @param array<string, mixed> $attributes
     *  @return array<string, mixed>
     */
    public static function canonicalAttributes(array $attributes): array
    {
        $attributes['first_name'] = self::normalizeNamePart((string) ($attributes['first_name'] ?? ''));
        $attributes['last_name'] = self::normalizeNamePart((string) ($attributes['last_name'] ?? ''));
        $attributes['middle_name'] = self::normalizeMiddleInitial($attributes['middle_name'] ?? null);

        if (array_key_exists('student_number', $attributes) && filled($attributes['student_number'])) {
            $attributes['student_number'] = trim((string) $attributes['student_number']);
        }

        return $attributes;
    }

    private static function normalizeNamePart(string $value): string
    {
        return Str::upper(Str::squish($value));
    }

    private static function sameMiddleName(?string $left, ?string $right): bool
    {
        return self::normalizeMiddleInitial($left) === self::normalizeMiddleInitial($right);
    }

    /** @return HasMany<GraduateLedger, $this> */
    public function graduateLedgers(): HasMany
    {
        return $this->hasMany(GraduateLedger::class);
    }

    /** @return HasMany<LawSchoolLedger, $this> */
    public function lawSchoolLedgers(): HasMany
    {
        return $this->hasMany(LawSchoolLedger::class);
    }

    /**
     * Returns the full formatted name: "LAST, FIRST M."
     */
    public function getFullNameAttribute(): string
    {
        $middle = $this->middle_name
            ? ' '.strtoupper(substr($this->middle_name, 0, 1)).'.'
            : '';

        return trim("{$this->last_name}, {$this->first_name}{$middle}");
    }

    /**
     * Calculates the outstanding balance for this student.
     * AR entries are charges; payment/adjustment entries are deductions.
     */
    public function balance(): float
    {
        $balance = $this->graduateLedgers()
            ->selectRaw("SUM(CASE WHEN entry_type = 'ar' THEN amount WHEN entry_type IN ('payment','adjustment') THEN -amount ELSE 0 END) as bal")
            ->value('bal');

        return $balance === null ? 0.0 : (float) $balance;
    }

    /**
     * Attempt to parse a raw "LAST, FIRST M." string into name components.
     * Returns an array with keys: last_name, first_name, middle_name.
     */
    /** @return array{last_name: string, first_name: string, middle_name: string|null} */
    public static function parseRawName(string $rawName): array
    {
        $rawName = Str::squish($rawName);

        if (str_contains($rawName, ',')) {
            [$last, $rest] = explode(',', $rawName, 2);
            $parts = preg_split('/\s+/', Str::squish($rest));

            if ($parts === false || $parts === []) {
                return [
                    'last_name' => trim($last),
                    'first_name' => '',
                    'middle_name' => null,
                ];
            }

            $parts = array_values(array_filter(
                $parts,
                fn (string $part): bool => ! preg_match('/^\([^)]*\)$/u', $part),
            ));

            if ($parts === []) {
                return [
                    'last_name' => trim($last),
                    'first_name' => '',
                    'middle_name' => null,
                ];
            }

            $suffix = null;
            $lastPart = Str::upper(rtrim(end($parts), '.,'));
            if (in_array($lastPart, ['JR', 'SR', 'II', 'III', 'IV', 'V'], true)) {
                $suffix = array_pop($parts);
            }

            $count = count($parts);
            $middle = null;

            if ($count === 1) {
                $first = $parts[0];
            } elseif ($count === 2) {
                if (self::isMiddleInitial($parts[1])) {
                    $first = $parts[0];
                    $middle = self::normalizeMiddleInitial($parts[1]);
                } else {
                    $first = implode(' ', $parts);
                }
            } else {
                $lastPart = $parts[$count - 1] ?? '';
                $middle = self::normalizeMiddleInitial($lastPart);
                $first = implode(' ', array_slice($parts, 0, $count - 1));
            }

            if ($suffix !== null) {
                $first = trim($first.' '.$suffix);
            }

            return [
                'last_name' => trim($last),
                'first_name' => trim($first),
                'middle_name' => $middle,
            ];
        }

        // Fallback: treat the whole thing as last name
        return [
            'last_name' => $rawName,
            'first_name' => '',
            'middle_name' => null,
        ];
    }

    private static function isMiddleInitial(string $value): bool
    {
        return preg_match('/^\p{L}[.,]?$/u', trim($value)) === 1;
    }

    public static function normalizeMiddleInitial(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (preg_match('/\p{L}/u', $value, $matches) !== 1) {
            return null;
        }

        return Str::upper($matches[0]);
    }
}
