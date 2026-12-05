import { cn } from '@/lib/utils';
import { FileUp, X } from 'lucide-react';
import { type ChangeEvent, type DragEvent, useId, useState } from 'react';

interface FileUploaderProps {
    /** Contoh: "image/jpeg,image/png,application/pdf" */
    accept?: string;
    multiple?: boolean;
    /** Batas ukuran per file (MB). Validasi akhir tetap di server. */
    maxSizeMb?: number;
    value: File[];
    onChange: (files: File[]) => void;
    error?: string;
}

export default function FileUploader({ accept, multiple = false, maxSizeMb = 5, value, onChange, error }: FileUploaderProps) {
    const inputId = useId();
    const [localError, setLocalError] = useState<string | null>(null);
    const [dragging, setDragging] = useState(false);

    const addFiles = (fileList: FileList | null) => {
        if (!fileList) {
            return;
        }

        const files = Array.from(fileList);
        const oversized = files.find((file) => file.size > maxSizeMb * 1024 * 1024);

        if (oversized) {
            setLocalError(`Ukuran file "${oversized.name}" melebihi ${maxSizeMb} MB.`);
            return;
        }

        setLocalError(null);
        onChange(multiple ? [...value, ...files] : files.slice(0, 1));
    };

    return (
        <div className="grid gap-2">
            <label
                htmlFor={inputId}
                onDragOver={(event: DragEvent) => {
                    event.preventDefault();
                    setDragging(true);
                }}
                onDragLeave={() => setDragging(false)}
                onDrop={(event: DragEvent) => {
                    event.preventDefault();
                    setDragging(false);
                    addFiles(event.dataTransfer.files);
                }}
                className={cn(
                    'hover:border-primary flex cursor-pointer flex-col items-center rounded-xl border border-dashed px-6 py-8 text-center transition-colors',
                    dragging && 'border-primary bg-primary/5',
                )}
            >
                <FileUp className="text-muted-foreground size-8" aria-hidden="true" />
                <span className="mt-2 text-sm font-medium">Tarik file ke sini atau klik untuk memilih</span>
                <span className="text-muted-foreground text-xs">Maksimal {maxSizeMb} MB per file</span>
                <input
                    id={inputId}
                    type="file"
                    className="sr-only"
                    accept={accept}
                    multiple={multiple}
                    onChange={(event: ChangeEvent<HTMLInputElement>) => {
                        addFiles(event.target.files);
                        event.target.value = '';
                    }}
                />
            </label>

            {value.length > 0 && (
                <ul className="grid gap-1.5">
                    {value.map((file, index) => (
                        <li key={`${file.name}-${index}`} className="bg-muted flex items-center justify-between rounded-md px-3 py-2 text-sm">
                            <span className="truncate">{file.name}</span>
                            <button
                                type="button"
                                className="text-muted-foreground hover:text-foreground"
                                onClick={() => onChange(value.filter((_, fileIndex) => fileIndex !== index))}
                                aria-label={`Hapus ${file.name}`}
                            >
                                <X className="size-4" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            {(localError || error) && <p className="text-destructive text-sm">{localError ?? error}</p>}
        </div>
    );
}
