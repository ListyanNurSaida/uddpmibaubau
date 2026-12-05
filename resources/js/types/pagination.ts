/**
 * Bentuk data paginator Laravel (`->paginate()->withQueryString()`)
 * yang dikirim ke halaman Inertia.
 */
export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: PaginationLink[];
}

/** Query standar tabel: halaman, jumlah baris, urutan, dan pencarian. */
export interface TableQuery {
    page?: number;
    per_page?: number | 'all';
    sort?: string;
    direction?: 'asc' | 'desc';
    search?: string;
    [filter: string]: string | number | undefined;
}
