import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Search, X } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';

interface FilterBarProps {
    search?: string;
    searchPlaceholder?: string;
    onSearch: (value: string) => void;
    onReset?: () => void;
    /** Filter tambahan (select status, DateRangeFilter, dll). */
    children?: ReactNode;
}

export default function FilterBar({ search = '', searchPlaceholder = 'Cari…', onSearch, onReset, children }: FilterBarProps) {
    const [value, setValue] = useState(search);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onSearch(value.trim());
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-3 md:flex-row md:flex-wrap md:items-end" role="search">
            <div className="relative md:w-72">
                <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden="true" />
                <Input
                    value={value}
                    onChange={(event) => setValue(event.target.value)}
                    placeholder={searchPlaceholder}
                    className="pl-9"
                    aria-label="Pencarian"
                />
            </div>
            {children}
            <div className="flex gap-2">
                <Button type="submit">Terapkan</Button>
                {onReset && (
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => {
                            setValue('');
                            onReset();
                        }}
                    >
                        <X />
                        Reset
                    </Button>
                )}
            </div>
        </form>
    );
}
