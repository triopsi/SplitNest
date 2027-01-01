<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Participant;
use App\Models\User;
use App\Support\Locales;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Preview and atomically import cost configurations without trusting foreign CSV IDs or mutable browser plans. */
final class ExpenseCsvImport
{
    public const FIELDS = ['name', 'payer', 'amount', 'currency', 'interval', 'start', 'end', 'split', 'shares', 'budget', 'savings', 'prices', 'notes', 'accounting'];

    public const REQUIRED = ['name', 'payer', 'amount', 'interval', 'start', 'split', 'shares'];

    public const MODES = ['new', 'all', 'replace'];

    /** @var array<string, list<string>> */
    private array $localizedAliases = [];

    /** Recognize canonical headers and all installed export languages; unmapped columns remain explicit.
     * @param  list<string>  $headers
     * @return array<string, string>
     */
    public function columns(array $headers): array
    {
        $mapping = array_fill_keys(self::FIELDS, '');
        foreach (self::FIELDS as $field) {
            $aliases = $this->aliases($field, 'expenses.export.columns.'.$field);
            $matches = array_keys(array_filter($headers, fn (string $header): bool => in_array($this->normalize($header), $aliases, true)));
            if (count($matches) === 1) {
                $mapping[$field] = (string) $matches[0];
            }
        }

        return $mapping;
    }

    /** Validate column assignments, including missing required and accidentally reused source columns.
     * @param  array{headers: list<string>, rows: list<array{line: int, cells: list<string>}>}  $document
     * @param  array<string, mixed>  $mapping
     */
    public function validateColumns(array $document, array $mapping): void
    {
        Validator::make(['columns' => $mapping], [
            'columns' => ['required', 'array:'.implode(',', self::FIELDS)],
            'columns.*' => ['nullable', 'integer', 'min:0', 'max:'.(count($document['headers']) - 1)],
            ...array_fill_keys(array_map(fn (string $key): string => 'columns.'.$key, self::REQUIRED), ['required', 'integer']),
        ])->validate();
        $assigned = array_filter($mapping, fn ($index): bool => $index !== '' && $index !== null);
        if (count(array_unique($assigned)) !== count($assigned)) {
            throw ValidationException::withMessages(['columns' => __('csv-import.duplicate_column')]);
        }
    }

    /** List all reference labels, offering a suggestion only for unique local names, never CSV IDs.
     * @param  array{headers: list<string>, rows: list<array{line: int, cells: list<string>}>}  $document
     * @param  array<string, string>  $mapping
     * @return array<string, array{kind: string, label: string, suggested: string}>
     */
    public function references(array $document, array $mapping): array
    {
        $this->validateColumns($document, $mapping);
        $references = [];
        $participants = Participant::all();
        $budgets = Budget::all();
        foreach ($document['rows'] as $row) {
            $values = $this->values($row['cells'], $mapping);
            $labels = [['payer', $values['payer']], ['budget', $values['budget']], ['budget', $values['savings']]];
            foreach ($this->shares($values['shares'], $this->choice($values['split'], 'split')) as $share) {
                $labels[] = ['participant', $share['name']];
            }
            foreach ($labels as [$kind, $label]) {
                if ($label === '') {
                    continue;
                }
                $models = $kind === 'budget' ? $budgets : $participants;
                $matches = $models->filter(fn ($model): bool => $this->normalize($model->name) === $this->normalize($label))->pluck('id')->map(strval(...))->all();
                if ($kind === 'payer' && in_array($this->normalize($label), $this->aliases('joint', 'expenses.joint_account.name'), true)) {
                    $matches[] = 'joint';
                }
                $references[$this->referenceKey($kind, $label)] = ['kind' => $kind, 'label' => $label, 'suggested' => count($matches) === 1 ? $matches[0] : ''];
            }
        }

        return $references;
    }

    /** Build a fresh read-only plan, showing row errors, duplicate matches and protected removals.
     * @param  array<string, string>  $mapping
     * @param  array<string, string>  $references
     * @return array{digest: string, rows: list<array{line: int, name: string, action: string, id: int|null, attributes: array<string, mixed>, errors: array<string, list<string>>}>, removals: list<array{id: int, name: string, blocked: bool}>, errors: list<string>, counts: array<string, int>}
     */
    public function preview(User $actor, string $csv, array $mapping, array $references, string $mode, string $delimiter = ';'): array
    {
        abort_unless($actor->is_admin, 403);
        Validator::make(['mode' => $mode], ['mode' => ['required', Rule::in(self::MODES)]])->validate();
        $document = app(ExpenseCsvReader::class)->read($csv, $delimiter);
        $this->validateColumns($document, $mapping);
        Validator::make(['references' => $references], ['references' => ['array', 'max:1500'], 'references.*' => ['nullable', 'string', 'max:20']])->validate();
        $existing = Expense::orderBy('id')->get();
        $groups = $existing->groupBy(fn (Expense $expense): string => $this->identity($expense->getAttributes()));
        $rows = $seen = $retained = [];
        $counts = ['create' => 0, 'update' => 0, 'skip' => 0, 'error' => 0, 'remove' => 0];
        foreach ($document['rows'] as $source) {
            $values = $this->values($source['cells'], $mapping);
            $row = ['line' => $source['line'], 'name' => $values['name'], 'action' => 'create', 'id' => null, 'attributes' => [], 'errors' => []];
            try {
                $attributes = $this->attributes($values, $references);
                $identity = $this->identity($attributes);
                $matches = $groups->get($identity, collect());
                if ($mode !== 'all' && ($matches->count() > 1 || ($mode === 'replace' && isset($seen[$identity])))) {
                    throw ValidationException::withMessages(['name' => __('csv-import.ambiguous')]);
                }
                $model = $mode === 'replace' && $matches->count() === 1 ? clone $matches->first() : new Expense;
                $model->fill($attributes);
                $model->validateScheduleFields();
                $model->validateAllocation();
                if ($mode === 'new' && ($matches->isNotEmpty() || isset($seen[$identity]))) {
                    if (isset($seen[$identity]) && $seen[$identity] !== $attributes) {
                        throw ValidationException::withMessages(['name' => __('csv-import.ambiguous')]);
                    }
                    $row['action'] = 'skip';
                } elseif ($model->exists) {
                    $row['action'] = 'update';
                    $row['id'] = $model->id;
                    $retained[] = $model->id;
                }
                $row['attributes'] = $attributes;
                $seen[$identity] = $attributes;
            } catch (ValidationException $exception) {
                $row['action'] = 'error';
                $row['errors'] = $exception->errors();
            }
            $counts[$row['action']]++;
            $rows[] = $row;
        }
        $removals = [];
        $errors = [];
        if ($mode === 'replace') {
            foreach ($existing->whereNotIn('id', $retained) as $expense) {
                $blocked = Income::where('expense_id', $expense->id)->exists();
                $removals[] = ['id' => $expense->id, 'name' => $expense->name, 'blocked' => $blocked];
                if ($blocked) {
                    $errors[] = __('csv-import.linked', ['name' => $expense->name]);
                }
            }
        }
        $counts['remove'] = count($removals);
        $state = [$existing->map(fn (Expense $model): array => $model->getRawOriginal())->all(), Income::whereNotNull('expense_id')->orderBy('id')->get()->toArray(), Participant::orderBy('id')->get()->toArray(), Budget::orderBy('id')->get()->toArray()];
        $digest = hash('sha256', json_encode([$csv, $mapping, $references, $mode, $delimiter, $state], JSON_THROW_ON_ERROR));

        return compact('digest', 'rows', 'removals', 'errors', 'counts');
    }

    /** Revalidate the accepted preview inside one transaction; stale input or any failed write rolls everything back.
     * @param  array<string, string>  $mapping
     * @param  array<string, string>  $references
     * @return array<string, int>
     */
    public function apply(User $actor, string $csv, array $mapping, array $references, string $mode, string $digest, bool $confirmed = false, string $delimiter = ';'): array
    {
        abort_unless($actor->is_admin, 403);
        if ($mode === 'replace' && ! $confirmed) {
            throw ValidationException::withMessages(['confirmed' => __('csv-import.confirm_required')]);
        }

        return DB::transaction(function () use ($actor, $csv, $mapping, $references, $mode, $digest, $delimiter): array {
            Expense::orderBy('id')->lockForUpdate()->get();
            $plan = $this->preview($actor, $csv, $mapping, $references, $mode, $delimiter);
            if (! hash_equals($plan['digest'], $digest)) {
                throw ValidationException::withMessages(['preview' => __('csv-import.stale')]);
            }
            if ($plan['counts']['error'] || $plan['errors']) {
                throw ValidationException::withMessages(['preview' => __('csv-import.fix_errors')]);
            }
            foreach ($plan['rows'] as $row) {
                if ($row['action'] === 'skip') {
                    continue;
                }
                $model = $row['id'] === null ? new Expense : Expense::findOrFail($row['id']);
                $model->fill($row['attributes'])->save();
            }
            foreach ($plan['removals'] as $removal) {
                Expense::findOrFail($removal['id'])->delete();
            }

            return $plan['counts'];
        });
    }

    /** Extract mapped fields, keeping names/notes literal and ignoring every unmapped export-only column.
     * @param  list<string>  $cells
     * @param  array<string, string>  $mapping
     * @return array<string, string>
     */
    private function values(array $cells, array $mapping): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $column = $mapping[$field] ?? '';
            $value = $column === '' || $column === null ? '' : ($cells[(int) $column] ?? '');
            $values[$field] = in_array($field, ['name', 'notes'], true) ? $value : trim($value);
        }

        return $values;
    }

    /** Convert readable configuration to the normal model fields and validate local references explicitly.
     * @param  array<string, string>  $values
     * @param  array<string, string>  $references
     * @return array<string, mixed>
     */
    private function attributes(array $values, array $references): array
    {
        $split = $this->choice($values['split'], 'split');
        $accounting = $this->choice($values['accounting'], 'accounting');
        if (! in_array($accounting, ['due', 'monthly'], true)) {
            throw ValidationException::withMessages(['accounting' => __('csv-import.accounting_error')]);
        }
        if ($values['currency'] !== '' && $values['currency'] !== 'EUR') {
            throw ValidationException::withMessages(['currency' => __('csv-import.currency_error')]);
        }
        if (! preg_match('/^(0|1|3|4|6|12)$/D', $values['interval'])) {
            throw ValidationException::withMessages(['interval' => __('csv-import.interval_error')]);
        }
        $prices = [];
        if ($values['prices'] !== '') {
            foreach (explode('|', $values['prices']) as $price) {
                if (! preg_match('/^\s*(\d{4}-\d{2}):\s*(\d{1,7}(?:[.,]\d{1,2})?)(?: EUR)?\s*$/D', $price, $matches)) {
                    throw ValidationException::withMessages(['price_changes' => __('csv-import.prices_error')]);
                }
                $prices[] = ['month' => $matches[1], 'amount' => Money::decimal(Money::cents($matches[2]))];
            }
        }
        $shares = array_map(function (array $share) use ($references): array {
            $result = ['participant_id' => $this->resolve('participant', $share['name'], $references)];
            if (isset($share['percentage'])) {
                $result['percentage'] = Money::decimal(Money::cents($share['percentage'], 'shares'));
            }

            return $result;
        }, $this->shares($values['shares'], $split));

        return [
            'name' => $values['name'], 'payer_id' => $this->resolve('payer', $values['payer'], $references),
            'amount_cents' => Money::cents($values['amount']), 'interval_months' => (int) $values['interval'],
            'start_month' => $values['start'], 'end_month' => $values['end'] ?: null,
            'split_mode' => $split, 'shares' => $shares,
            'budget_id' => $values['budget'] === '' ? null : $this->resolve('budget', $values['budget'], $references),
            'savings_budget_id' => $values['savings'] === '' ? null : $this->resolve('budget', $values['savings'], $references),
            'price_changes' => $prices, 'notes' => $values['notes'],
            'monthly_distribution' => $accounting === 'monthly',
        ];
    }

    /** Read export-style participant lists, with explicit percentages only for percentage splits.
     * @return list<array{name: string, percentage?: string}>
     */
    private function shares(string $value, string $split): array
    {
        if ($value === '') {
            return [];
        }

        return array_map(function (string $entry) use ($split): array {
            if ($split === 'percentage' && preg_match('/^(.*?)\s+\((\d{1,3}(?:[.,]\d{1,2})?)%\)$/uD', trim($entry), $matches)) {
                return ['name' => trim($matches[1]), 'percentage' => $matches[2]];
            }

            return ['name' => trim($entry)];
        }, explode('|', $value));
    }

    /** Accept canonical values or a uniquely matching label from any installed export language. */
    private function choice(string $value, string $field): string
    {
        $keys = $field === 'split' ? Expense::MODE_KEYS : ['due', 'monthly'];
        $normalized = $this->normalize($value);
        if (in_array($normalized, $keys, true)) {
            return $normalized;
        }

        $matches = [];
        foreach ($keys as $key) {
            $path = $field === 'split' ? 'expenses.modes.'.$key : ($key === 'due' ? 'schedule.on_due_date' : 'schedule.monthly_distribution');
            if (in_array($normalized, $this->aliases($key, $path), true)) {
                $matches[] = $key;
            }
        }

        if (count($matches) === 1) {
            return $matches[0];
        }

        return $value === '' && $field === 'accounting' ? 'due' : $value;
    }

    /** Normalize and deduplicate explicit labels across all installed locales, without treating missing translation keys as labels.
     * @return list<string>
     */
    private function aliases(string $canonical, string $translationKey): array
    {
        if (! isset($this->localizedAliases[$translationKey])) {
            $labels = [$canonical];
            foreach (array_keys(Locales::available()) as $locale) {
                $label = Lang::get($translationKey, [], $locale, false);
                if (is_string($label) && $label !== $translationKey && $label !== '') {
                    $labels[] = $label;
                }
            }

            $this->localizedAliases[$translationKey] = array_values(array_unique(array_map($this->normalize(...), $labels)));
        }

        return $this->localizedAliases[$translationKey];
    }

    /** Resolve only administrator-approved local IDs; names and foreign numeric IDs are never lookup shortcuts.
     * @param  array<string, string>  $references
     */
    private function resolve(string $kind, string $label, array $references): ?int
    {
        $id = $references[$this->referenceKey($kind, $label)] ?? '';
        if ($kind === 'payer' && $id === 'joint') {
            return null;
        }
        $model = $kind === 'budget' ? Budget::class : Participant::class;
        if (! ctype_digit((string) $id) || ! $model::whereKey($id)->exists()) {
            throw ValidationException::withMessages([$kind => __('csv-import.reference_error', ['name' => $label])]);
        }

        return (int) $id;
    }

    /** Keep identity independent of foreign IDs and mutable prices, notes or allocation rules.
     * @param  array<string, mixed>  $attributes
     */
    private function identity(array $attributes): string
    {
        return json_encode([$this->normalize($attributes['name']), $attributes['payer_id'], $attributes['start_month'], (int) $attributes['interval_months']], JSON_THROW_ON_ERROR);
    }

    /** Use a stable form-safe key for each distinct reference label. */
    private function referenceKey(string $kind, string $label): string
    {
        return $kind.'_'.hash('sha256', $label);
    }

    /** Compare names without case or surrounding whitespace while preserving the original stored text. */
    private function normalize(string $value): string
    {
        return mb_strtolower(trim($value), 'UTF-8');
    }
}
