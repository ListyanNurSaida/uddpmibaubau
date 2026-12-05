import { cn } from '@/lib/utils';
import { forwardRef, type SelectHTMLAttributes } from 'react';

/**
 * Select bawaan browser bergaya input. Dipakai untuk form & filter karena
 * mendukung opsi kosong dan aksesibel di perangkat mobile.
 */
const NativeSelect = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement>>(({ className, children, ...props }, ref) => (
    <select
        ref={ref}
        className={cn(
            'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-10 w-full rounded-md border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden disabled:cursor-not-allowed disabled:opacity-50',
            className,
        )}
        {...props}
    >
        {children}
    </select>
));
NativeSelect.displayName = 'NativeSelect';

export default NativeSelect;
