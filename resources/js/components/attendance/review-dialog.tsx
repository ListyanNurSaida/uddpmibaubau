import InputError from '@/components/input-error';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useState } from 'react';

interface ReviewDialogProps {
    /** URL approve/reject; null = tertutup. */
    target: { url: string; decision: 'approve' | 'reject'; title: string } | null;
    onClose: () => void;
}

/** Dialog persetujuan/penolakan pengajuan. Penolakan wajib menyertakan alasan. */
export default function ReviewDialog({ target, onClose }: ReviewDialogProps) {
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const isReject = target?.decision === 'reject';

    const close = () => {
        setNote('');
        setError(undefined);
        onClose();
    };

    const submit = () => {
        if (!target) {
            return;
        }

        router.post(
            target.url,
            { note },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: close,
                onError: (errors) => setError(errors.note ?? errors.status),
            },
        );
    };

    return (
        <Dialog open={target !== null} onOpenChange={(open) => !open && close()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{isReject ? 'Tolak pengajuan' : 'Setujui pengajuan'}</DialogTitle>
                    <DialogDescription>{target?.title}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-2">
                    <Label htmlFor="review-note">{isReject ? 'Alasan penolakan' : 'Catatan (opsional)'}</Label>
                    <Textarea id="review-note" value={note} onChange={(event) => setNote(event.target.value)} rows={3} />
                    <InputError message={error} />
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={close} disabled={processing}>
                        Batal
                    </Button>
                    <Button variant={isReject ? 'destructive' : 'default'} onClick={submit} disabled={processing || (isReject && note.trim() === '')}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        {isReject ? 'Tolak' : 'Setujui'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
