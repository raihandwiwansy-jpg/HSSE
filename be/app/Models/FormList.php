<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One checklist of one form: its items, in order.
 *
 * Documents keep the labels that were ticked. So that an old document still
 * reads as it was filled after admin HSE changes a list, each document also
 * keeps a copy of the lists it was filled against (see snapshot()).
 */
class FormList extends Model
{
    /** Forms with checklists, and what they are called on the admin screen. */
    const FORMS = [
        'safety_patrol' => 'Safety Patrol',
        'safety_behavior' => 'Safety Behavior Observation',
        'gwp' => 'GWP (General Work Permit)',
        'hwp' => 'HWP (Hot Work Permit)',
        'cse' => 'CSE (Confined Space Entry)',
        'elp' => 'ELP (Electrical Work Permit)',
        'ewp' => 'EWP (Excavation Work Permit)',
        // No checklist of its own that can be changed, but it takes extra fields.
        'lwp' => 'LWP (Lifting Work Permit)',
        'rwp' => 'RWP (Radiography Work Permit)',
        'whp' => 'WHP (Working at Height Permit)',
        'hse_verification' => 'Verifikasi HSSE',
    ];

    /**
     * Forms made of free categories: admin HSE may add, rename, reorder and
     * switch off whole lists. The lists of the other forms are tied to a fixed
     * place on the official form, so only their items change.
     */
    const CATEGORY_FORMS = ['safety_patrol', 'safety_behavior'];

    /** Server-written keys inside a document's data; never taken from the client. */
    const SNAPSHOT_LISTS = '_lists';
    const SNAPSHOT_FIELDS = '_fields';

    protected $fillable = ['form', 'key', 'title', 'items', 'meta', 'urutan', 'is_active', 'is_default', 'updated_by'];

    protected $casts = [
        'items' => 'array',
        'meta' => 'array',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
    ];

    /** The lists the application ships with. */
    public static function defaults(): array
    {
        static $defaults = null;

        if ($defaults === null) {
            $defaults = json_decode(file_get_contents(database_path('data/form_lists.json')), true);
        }

        return $defaults;
    }

    public static function defaultOf(string $form, string $key): ?array
    {
        foreach (self::defaults() as $list) {
            if ($list['form'] === $form && $list['key'] === $key) {
                return $list;
            }
        }

        return null;
    }

    /** Add the shipped lists that are not in the table yet. Lists already there are left as they are. */
    public static function seedDefaults(): void
    {
        $existing = self::all(['form', 'key'])->map(fn (self $list) => "{$list->form}.{$list->key}")->flip();
        $position = [];

        foreach (self::defaults() as $list) {
            $position[$list['form']] = ($position[$list['form']] ?? 0) + 1;
            if (isset($existing["{$list['form']}.{$list['key']}"])) {
                continue;
            }

            self::create([
                'form' => $list['form'],
                'key' => $list['key'],
                'title' => $list['title'],
                'items' => $list['items'],
                'meta' => $list['meta'] ?? null,
                'urutan' => $position[$list['form']],
                'is_active' => true,
                'is_default' => true,
            ]);
        }
    }

    public function scopeOfForm($query, string $form)
    {
        return $query->where('form', $form)->orderBy('urutan')->orderBy('id');
    }

    /** True when the list differs from what the application ships with. */
    public function isChanged(): bool
    {
        if (!$this->is_default) {
            return false;
        }

        $default = self::defaultOf($this->form, $this->key);

        return !$default
            || $default['title'] !== $this->title
            || $default['items'] !== $this->items
            || !$this->is_active;
    }

    /**
     * The active lists of a form as they are right now, to be stored with a
     * document: [key => ['title' => ..., 'items' => [...], 'meta' => ...]].
     */
    public static function snapshot(string $form): array
    {
        return self::ofForm($form)->where('is_active', true)->get()
            ->mapWithKeys(fn (self $list) => [$list->key => array_filter([
                'title' => $list->title,
                'items' => array_values($list->items ?? []),
                'meta' => $list->meta,
            ], fn ($value) => $value !== null)])
            ->all();
    }

    /** The items of one list, or an empty array when the list is missing or switched off. */
    public static function itemsOf(string $form, string $key): array
    {
        $list = self::where('form', $form)->where('key', $key)->where('is_active', true)->first();

        return $list ? array_values($list->items ?? []) : [];
    }

    /** What HSE must tick before approving a permit of this type. */
    public static function hseVerificationItems(string $jenis): array
    {
        // The GWP's own section C is the HSE list of the GWP.
        return $jenis === 'gwp' ? self::itemsOf('gwp', 'checklist_hse') : self::itemsOf('hse_verification', $jenis);
    }

    /**
     * The extra fields admin HSE configured for a form, to be stored with a
     * document so their labels survive a later change: [[name, label, type], ...].
     */
    public static function fieldSnapshot(string $form): array
    {
        return MasterPermitField::where('permit_type', $form)->where('is_active', true)
            ->orderBy('urutan')->orderBy('id')->get()
            ->map(fn (MasterPermitField $field) => [
                'name' => $field->field_name,
                'label' => $field->field_label,
                'type' => $field->field_type,
            ])
            ->all();
    }

    /** Put the current lists and extra fields into a document's data, replacing whatever the client sent. */
    public static function stamp(array $data, string $form): array
    {
        $data[self::SNAPSHOT_LISTS] = self::snapshot($form);
        $data[self::SNAPSHOT_FIELDS] = self::fieldSnapshot($form);

        return $data;
    }
}
