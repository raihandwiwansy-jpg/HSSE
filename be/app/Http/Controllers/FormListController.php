<?php

namespace App\Http\Controllers;

use App\Models\FormList;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The checklists of the forms. Everyone reads them (the forms are built from
 * them); admin HSE changes them under Master Data > Kustomisasi Form.
 */
class FormListController extends Controller
{
    use ApiResponse;

    /** Lists of one form (`?form=`), or of every form. Others than admin only get the active ones. */
    public function index(Request $request)
    {
        $query = FormList::query()->orderBy('form')->orderBy('urutan')->orderBy('id');

        if ($request->filled('form')) {
            $query->where('form', $request->form);
        }
        if ($request->user()->role !== 'admin' || !$request->boolean('all')) {
            $query->where('is_active', true);
        }

        return $this->success($query->get()->map(fn (FormList $list) => $this->present($list))->values());
    }

    /** The forms that have lists, for the admin screen. */
    public function forms()
    {
        return $this->success(collect(FormList::FORMS)->map(fn (string $label, string $form) => [
            'form' => $form,
            'label' => $label,
            'categories' => in_array($form, FormList::CATEGORY_FORMS, true),
        ])->values());
    }

    /** A new category. Only the forms that are made of free categories take one. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'form' => ['required', Rule::in(FormList::CATEGORY_FORMS)],
            'title' => 'required|string|max:150',
        ], [], ['title' => 'nama kategori']);
        $items = $this->validItems($request);

        // A report keeps a category's answers under the category key, next to its own
        // fields (observasi, extra, ...). The prefix keeps a category called "Extra" or
        // "Observasi" from landing on one of those.
        $base = 'kat_' . (Str::limit(Str::slug($data['title'], '_'), 60, '') ?: 'kategori');
        $key = $base;
        for ($n = 2; FormList::where('form', $data['form'])->where('key', $key)->exists(); $n++) {
            $key = "{$base}_{$n}";
        }

        $list = FormList::create([
            'form' => $data['form'],
            'key' => $key,
            'title' => trim($data['title']),
            'items' => $items,
            'meta' => ['lainnya' => true],
            'urutan' => (int) FormList::where('form', $data['form'])->max('urutan') + 1,
            'is_active' => true,
            'is_default' => false,
            'updated_by' => $request->user()->id,
        ]);

        return $this->success($this->present($list), 'Kategori berhasil ditambahkan', 201);
    }

    public function update(Request $request, $id)
    {
        $list = FormList::findOrFail($id);
        $isCategory = in_array($list->form, FormList::CATEGORY_FORMS, true);

        $data = $request->validate([
            'title' => 'sometimes|required|string|max:150',
            'is_active' => 'sometimes|boolean',
        ], [], ['title' => 'nama kategori']);

        $changes = ['updated_by' => $request->user()->id];
        if ($request->has('items')) {
            $changes['items'] = $this->validItems($request);
        }
        // Only a free category can be renamed or switched off: the other lists
        // sit at a fixed place on the official form.
        if ($isCategory && isset($data['title'])) {
            $changes['title'] = trim($data['title']);
        }
        if ($isCategory && array_key_exists('is_active', $data)) {
            $changes['is_active'] = (bool) $data['is_active'];
        }

        $list->update($changes);

        return $this->success($this->present($list), 'Daftar berhasil disimpan');
    }

    /** Back to the list the application ships with. */
    public function reset(Request $request, $id)
    {
        $list = FormList::findOrFail($id);
        $default = FormList::defaultOf($list->form, $list->key);

        if (!$list->is_default || !$default) {
            return $this->error('Kategori ini dibuat sendiri, jadi tidak punya daftar bawaan', 422);
        }

        $list->update([
            'title' => $default['title'],
            'items' => $default['items'],
            'is_active' => true,
            'updated_by' => $request->user()->id,
        ]);

        return $this->success($this->present($list), 'Daftar dikembalikan ke bawaan');
    }

    /** Remove a category an admin added. A shipped list can only be switched off. */
    public function destroy($id)
    {
        $list = FormList::findOrFail($id);

        if ($list->is_default) {
            return $this->error('Daftar bawaan tidak bisa dihapus. Nonaktifkan saja bila tidak dipakai.', 422);
        }

        $list->delete();

        return $this->success(null, 'Kategori dihapus');
    }

    /** The order of the categories of one form. */
    public function reorder(Request $request)
    {
        $data = $request->validate([
            'form' => ['required', Rule::in(FormList::CATEGORY_FORMS)],
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|distinct',
        ]);

        $ids = FormList::where('form', $data['form'])->pluck('id')->all();
        if (array_diff($ids, $data['ids']) || array_diff($data['ids'], $ids)) {
            return $this->error('Urutan harus memuat semua kategori form ini', 422);
        }

        DB::transaction(function () use ($data) {
            foreach (array_values($data['ids']) as $position => $id) {
                FormList::where('id', $id)->update(['urutan' => $position + 1]);
            }
        });

        return $this->success(
            FormList::ofForm($data['form'])->get()->map(fn (FormList $list) => $this->present($list))->values(),
            'Urutan kategori disimpan'
        );
    }

    // ------------------------------------------------------------------

    /** Items as they are stored: trimmed, no blanks, no repeats (a label identifies the item). */
    private function validItems(Request $request): array
    {
        $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*' => 'required|string|max:255',
        ], [
            'items.required' => 'Daftar harus punya paling sedikit satu butir.',
            'items.min' => 'Daftar harus punya paling sedikit satu butir.',
            'items.max' => 'Satu daftar paling banyak 100 butir.',
            'items.*.required' => 'Butir tidak boleh kosong.',
            'items.*.max' => 'Satu butir paling panjang 255 karakter.',
        ]);

        $items = [];
        $seen = [];
        foreach ($request->input('items') as $item) {
            $item = trim(preg_replace('/\s+/u', ' ', (string) $item));
            $fold = mb_strtolower($item);
            if ($item === '') {
                abort(response()->json(['success' => false, 'message' => 'Butir tidak boleh kosong.', 'errors' => ['items' => ['Butir tidak boleh kosong.']]], 422));
            }
            if (isset($seen[$fold])) {
                abort(response()->json(['success' => false, 'message' => "Butir \"{$item}\" ada dua kali.", 'errors' => ['items' => ["Butir \"{$item}\" ada dua kali."]]], 422));
            }
            $seen[$fold] = true;
            $items[] = $item;
        }

        return $items;
    }

    private function present(FormList $list): array
    {
        return [
            'id' => $list->id,
            'form' => $list->form,
            'key' => $list->key,
            'title' => $list->title,
            'items' => array_values($list->items ?? []),
            'meta' => $list->meta,
            'urutan' => $list->urutan,
            'is_active' => $list->is_active,
            'is_default' => $list->is_default,
            'is_changed' => $list->isChanged(),
        ];
    }
}
