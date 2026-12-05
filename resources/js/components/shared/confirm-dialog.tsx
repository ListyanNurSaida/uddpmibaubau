import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { LoaderCircle } from 'lucide-react';
import { useState } from 'react';

interface ConfirmDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    destructive?: boolean;
    processing?: boolean;
    /** Wajibkan alasan (pembatalan, penolakan, reversal, dll). */
    requireReason?: boolean;
    onConfirm: (reason?: string) => void;
}

export default function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel = 'Ya, lanjutkan',
    cancelLabel = 'Batal',
    destructive = false,
    processing = false,
    requireReason = false,
    onConfirm,
}: ConfirmDialogProps) {
    const [reason, setReason] = useState('');
    const isReasonMissing = requireReason && reason.trim() === '';

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!value) {
                    setReason('');
                }
                onOpenChange(value);
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    {description && <DialogDescription>{description}</DialogDescription>}
                </DialogHeader>

                {requireReason && (
                    <div className="grid gap-2">
                        <Label htmlFor="confirm-reason">Alasan</Label>
                        <textarea
                            id="confirm-reason"
                            className="border-input bg-background focus-visible:ring-ring min-h-24 rounded-md border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-hidden"
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            required
                        />
                    </div>
                )}

                <DialogFooter className="gap-2">
                    <Button variant="outline" onClick={() => onOpenChange(false)} disabled={processing}>
                        {cancelLabel}
                    </Button>
                    <Button
                        variant={destructive ? 'destructive' : 'default'}
                        onClick={() => onConfirm(requireReason ? reason.trim() : undefined)}
                        disabled={processing || isReasonMissing}
                    >
                        {processing && <LoaderCircle className="animate-spin" />}
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
