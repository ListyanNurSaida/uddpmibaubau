<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;

/**
 * Standar pagination, pengurutan, dan pencarian sisi server untuk semua
 * DataTable. Kolom sort/pencarian wajib di-whitelist oleh pemanggil.
 *
 * Contoh:
 *   TableQuery::fromRequest($request, sortable: ['name', 'created_at'], searchable: ['name', 'email'])
 *       ->apply(User::query())
 */
class TableQuery
{
    /**
     * @param  list<string>  $sortable
     * @param  list<string>  $searchable
     */
    public function __construct(
        public readonly ?string $search,
        public readonly ?string $sort,
        public readonly string $direction,
        public readonly int $perPage,
        public readonly array $sortable = [],
        public readonly array $searchable = [],
    ) {}

    /**
     * @param  list<string>  $sortable
     * @param  list<string>  $searchable
     */
    public static function fromRequest(
        Request $request,
        array $sortable = [],
        array $searchable = [],
        ?string $defaultSort = null,
        string $defaultDirection = 'desc',
    ): self {
        $sort = $request->string('sort')->toString();
        $direction = strtolower($request->string('direction')->toString());

        return new self(
            search: $request->filled('search') ? mb_substr(trim($request->string('search')->toString()), 0, 100) : null,
            sort: in_array($sort, $sortable, true) ? $sort : $defaultSort,
            direction: in_array($direction, ['asc', 'desc'], true) ? $direction : $defaultDirection,
            perPage: self::resolvePerPage($request->input('per_page'), $request->user()),
            sortable: $sortable,
            searchable: $searchable,
        );
    }

    /**
     * Nilai per_page hanya boleh dari daftar pengaturan global. Bila tidak
     * dikirim, dipakai preferensi pengguna lalu bawaan global. "all" hanya
     * bila diizinkan dan dibatasi batas aman (max_rows).
     */
    public static function resolvePerPage(mixed $value, ?User $user = null): int
    {
        $settings = self::settings($user);

        if ($value === 'all' && $settings['allow_all']) {
            return $settings['max_rows'];
        }

        return in_array((int) $value, $settings['options'], true) ? (int) $value : $settings['default'];
    }

    /**
     * Pengaturan tabel efektif untuk pengguna (dibagikan ke frontend).
     *
     * @return array{options: list<int>, allow_all: bool, max_rows: int, default: int, global_default: int}
     */
    public static function settings(?User $user = null): array
    {
        $options = array_values(array_map('intval', (array) config('udd.table.per_page_options', [10, 25, 50, 100])));
        $globalDefault = (int) config('udd.table.default_per_page', 10);
        $globalDefault = in_array($globalDefault, $options, true) ? $globalDefault : ($options[0] ?? 10);
        $preferred = (int) ($user?->preferences['table_per_page'] ?? 0);

        return [
            'options' => $options,
            'allow_all' => (bool) config('udd.table.allow_all', true),
            'max_rows' => (int) config('udd.table.max_rows', 500),
            'default' => in_array($preferred, $options, true) ? $preferred : $globalDefault,
            'global_default' => $globalDefault,
        ];
    }

    /**
     * @template TBuilder of EloquentBuilder|QueryBuilder
     *
     * @param  TBuilder  $query
     */
    public function apply(EloquentBuilder|QueryBuilder $query): LengthAwarePaginator
    {
        if ($this->search !== null && $this->searchable !== []) {
            $term = '%'.addcslashes($this->search, '%_\\').'%';

            $query->where(function ($builder) use ($term): void {
                foreach ($this->searchable as $column) {
                    $builder->orWhere($column, 'like', $term);
                }
            });
        }

        if ($this->sort !== null) {
            $query->orderBy($this->sort, $this->direction);
        }

        return $query->paginate($this->perPage)->withQueryString();
    }
}
