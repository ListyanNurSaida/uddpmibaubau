import { Button } from '@/components/ui/button';
import { Camera, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

interface CameraCaptureProps {
    /** Dipanggil dengan foto JPEG hasil tangkapan, atau null saat diulang. */
    onCapture: (file: File | null) => void;
    maxWidth?: number;
}

/**
 * Mengambil foto langsung dari kamera (bukan dari galeri) via getUserMedia.
 */
export default function CameraCapture({ onCapture, maxWidth = 960 }: CameraCaptureProps) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const [status, setStatus] = useState<'idle' | 'starting' | 'live' | 'captured' | 'error'>('idle');
    const [error, setError] = useState<string | null>(null);
    const [preview, setPreview] = useState<string | null>(null);

    const stop = useCallback(() => {
        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
    }, []);

    useEffect(() => stop, [stop]);

    useEffect(() => {
        return () => {
            if (preview) {
                URL.revokeObjectURL(preview);
            }
        };
    }, [preview]);

    const start = async () => {
        setError(null);

        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            setStatus('error');
            setError('Kamera tidak tersedia. Gunakan browser terbaru melalui koneksi aman (HTTPS).');
            return;
        }

        setStatus('starting');

        try {
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 } }, audio: false });
            streamRef.current = stream;

            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                await videoRef.current.play();
            }

            setStatus('live');
        } catch (cause) {
            const name = cause instanceof DOMException ? cause.name : '';
            setStatus('error');
            setError(
                name === 'NotAllowedError'
                    ? 'Izin kamera ditolak. Izinkan akses kamera di pengaturan situs browser, lalu coba lagi.'
                    : 'Kamera tidak dapat dibuka. Pastikan tidak sedang dipakai aplikasi lain.',
            );
        }
    };

    const capture = () => {
        const video = videoRef.current;

        if (!video || video.videoWidth === 0) {
            return;
        }

        const scale = Math.min(1, maxWidth / video.videoWidth);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        canvas.getContext('2d')?.drawImage(video, 0, 0, canvas.width, canvas.height);

        canvas.toBlob(
            (blob) => {
                if (!blob) {
                    return;
                }

                const file = new File([blob], `absen-${Date.now()}.jpg`, { type: 'image/jpeg' });
                setPreview(URL.createObjectURL(blob));
                setStatus('captured');
                stop();
                onCapture(file);
            },
            'image/jpeg',
            0.82,
        );
    };

    const retake = () => {
        setPreview(null);
        onCapture(null);
        void start();
    };

    return (
        <div className="grid gap-3">
            <div className="bg-muted relative aspect-[4/3] overflow-hidden rounded-xl">
                {preview ? (
                    <img src={preview} alt="Foto absen" className="size-full object-cover" />
                ) : (
                    <video ref={videoRef} className="size-full -scale-x-100 object-cover" playsInline muted />
                )}
                {status !== 'live' && status !== 'captured' && (
                    <div className="absolute inset-0 flex flex-col items-center justify-center gap-3 p-4 text-center">
                        <Camera className="text-muted-foreground size-10" />
                        {error && <p className="text-destructive text-sm">{error}</p>}
                        <Button type="button" variant="outline" onClick={start} disabled={status === 'starting'}>
                            {status === 'starting' ? 'Membuka kamera…' : 'Buka Kamera'}
                        </Button>
                    </div>
                )}
            </div>
            {status === 'live' && (
                <Button type="button" onClick={capture}>
                    <Camera />
                    Ambil Foto
                </Button>
            )}
            {status === 'captured' && (
                <Button type="button" variant="outline" onClick={retake}>
                    <RefreshCw />
                    Ulangi Foto
                </Button>
            )}
        </div>
    );
}
