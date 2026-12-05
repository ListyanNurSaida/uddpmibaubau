import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Camera, ScanLine } from 'lucide-react';
import { type FormEventHandler, useEffect, useRef, useState } from 'react';

interface DetectedBarcode {
    rawValue: string;
}

interface BarcodeDetectorInstance {
    detect: (source: HTMLVideoElement) => Promise<DetectedBarcode[]>;
}

type BarcodeDetectorConstructor = new (options?: { formats?: string[] }) => BarcodeDetectorInstance;

function detectorClass(): BarcodeDetectorConstructor | null {
    return typeof window !== 'undefined' && 'BarcodeDetector' in window
        ? (window as unknown as { BarcodeDetector: BarcodeDetectorConstructor }).BarcodeDetector
        : null;
}

/**
 * Masukan kode untuk scanner barcode USB/Bluetooth (mode keyboard: ketik + Enter)
 * dan kamera perangkat bila browser mendukung BarcodeDetector (Chrome/Edge Android & desktop tertentu).
 */
export default function ScanInput({
    onScan,
    placeholder = 'Pindai atau ketik kode…',
    id,
    submitLabel = 'Buka',
    value,
    onValueChange,
    autoFocus,
}: {
    onScan: (code: string) => void;
    placeholder?: string;
    id?: string;
    submitLabel?: string | null;
    value?: string;
    onValueChange?: (value: string) => void;
    autoFocus?: boolean;
}) {
    const [internal, setInternal] = useState('');
    const [cameraOpen, setCameraOpen] = useState(false);
    const current = value ?? internal;
    const setCurrent = onValueChange ?? setInternal;
    const cameraSupported = detectorClass() !== null;

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        event.stopPropagation();
        const code = current.trim();

        if (code !== '') {
            onScan(code);
        }
    };

    return (
        <div className="flex gap-2">
            <div className="relative flex-1">
                <ScanLine className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                <Input
                    id={id}
                    value={current}
                    onChange={(event) => setCurrent(event.target.value)}
                    onKeyDown={(event) => event.key === 'Enter' && submit(event)}
                    placeholder={placeholder}
                    className="pl-9 font-mono uppercase"
                    autoComplete="off"
                    autoFocus={autoFocus}
                />
            </div>
            {cameraSupported && (
                <Button type="button" variant="outline" size="icon" onClick={() => setCameraOpen(true)} aria-label="Pindai dengan kamera">
                    <Camera />
                </Button>
            )}
            {submitLabel && (
                <Button type="button" variant="secondary" onClick={submit}>
                    {submitLabel}
                </Button>
            )}
            {cameraOpen && (
                <CameraScanner
                    onClose={() => setCameraOpen(false)}
                    onDetected={(code) => {
                        setCameraOpen(false);
                        setCurrent(code);
                        onScan(code);
                    }}
                />
            )}
        </div>
    );
}

function CameraScanner({ onClose, onDetected }: { onClose: () => void; onDetected: (code: string) => void }) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const [error, setError] = useState<string | null>(null);
    const detectedRef = useRef(onDetected);
    detectedRef.current = onDetected;

    useEffect(() => {
        const Detector = detectorClass();
        let stream: MediaStream | null = null;
        let frame = 0;
        let stopped = false;

        if (!Detector) {
            setError('Browser ini belum mendukung pemindaian kamera. Gunakan scanner barcode atau ketik kode.');
            return;
        }

        const detector = new Detector({ formats: ['code_128', 'qr_code', 'ean_13', 'code_39'] });

        navigator.mediaDevices
            .getUserMedia({ video: { facingMode: 'environment' } })
            .then((media) => {
                stream = media;

                if (!videoRef.current) {
                    return;
                }

                videoRef.current.srcObject = media;
                void videoRef.current.play();

                const scan = async () => {
                    if (stopped || !videoRef.current) {
                        return;
                    }

                    try {
                        const codes = await detector.detect(videoRef.current);

                        if (codes.length > 0 && codes[0].rawValue) {
                            stopped = true;
                            detectedRef.current(codes[0].rawValue);
                            return;
                        }
                    } catch {
                        // Frame belum siap; coba lagi.
                    }

                    frame = window.setTimeout(scan, 250);
                };

                frame = window.setTimeout(scan, 400);
            })
            .catch(() => setError('Akses kamera ditolak atau tidak tersedia (kamera hanya dapat dipakai pada HTTPS).'));

        return () => {
            stopped = true;
            window.clearTimeout(frame);
            stream?.getTracks().forEach((track) => track.stop());
        };
    }, []);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Pindai barcode</DialogTitle>
                    <DialogDescription>Arahkan kamera ke barcode kantong, donasi, atau kartu pendonor.</DialogDescription>
                </DialogHeader>
                {error ? (
                    <p className="text-destructive text-sm">{error}</p>
                ) : (
                    <video ref={videoRef} className="aspect-video w-full rounded-lg bg-black object-cover" muted playsInline />
                )}
            </DialogContent>
        </Dialog>
    );
}
