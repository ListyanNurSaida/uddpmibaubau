import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { RotateCcw } from 'lucide-react';
import { type PointerEvent, useEffect, useId, useRef, useState } from 'react';

interface SignaturePadProps {
    label?: string;
    onChange: (dataUrl: string | null) => void;
    height?: number;
}

const INK_COLORS = [
    { value: '#0f172a', label: 'Hitam' },
    { value: '#1e3a8a', label: 'Biru Tua' },
    { value: '#1d4ed8', label: 'Biru' },
];

/**
 * Memangkas margin transparan di sekeliling goresan agar ukuran tampilan
 * tanda tangan di cetak/PDF tetap proporsional (tidak mengecil karena ruang kosong).
 */
function exportTrimmedPng(source: HTMLCanvasElement): string | null {
    const ctx = source.getContext('2d');
    if (!ctx || source.width === 0 || source.height === 0) {
        return null;
    }

    const { data, width, height } = ctx.getImageData(0, 0, source.width, source.height);
    let minX = width;
    let minY = height;
    let maxX = -1;
    let maxY = -1;

    for (let y = 0; y < height; y++) {
        const rowOffset = y * width * 4;
        for (let x = 0; x < width; x++) {
            if (data[rowOffset + x * 4 + 3] > 8) {
                if (x < minX) minX = x;
                if (x > maxX) maxX = x;
                if (y < minY) minY = y;
                if (y > maxY) maxY = y;
            }
        }
    }

    if (maxX < minX || maxY < minY) {
        return null;
    }

    const pad = 16;
    const cropX = Math.max(0, minX - pad);
    const cropY = Math.max(0, minY - pad);
    const cropW = Math.min(width - cropX, maxX - minX + 1 + pad * 2);
    const cropH = Math.min(height - cropY, maxY - minY + 1 + pad * 2);

    const trimmed = document.createElement('canvas');
    trimmed.width = cropW;
    trimmed.height = cropH;
    const out = trimmed.getContext('2d');
    if (!out) {
        return source.toDataURL('image/png');
    }

    out.drawImage(source, cropX, cropY, cropW, cropH, 0, 0, cropW, cropH);

    return trimmed.toDataURL('image/png');
}

/**
 * Kanvas tanda tangan digital langsung (mouse, sentuh, maupun stylus).
 * Menghasilkan data URL PNG berlatar transparan untuk ditempelkan ke surat.
 */
export default function SignaturePad({ label = 'Tanda Tangan Digital', onChange, height = 160 }: SignaturePadProps) {
    const strokeWidthId = useId();
    const smoothingId = useId();
    const canvasRef = useRef<HTMLCanvasElement | null>(null);
    const drawingRef = useRef(false);
    const lastPointRef = useRef<{ x: number; y: number } | null>(null);
    const filteredPointRef = useRef<{ x: number; y: number } | null>(null);
    const inkColorRef = useRef('#0f172a');
    const strokeWidthRef = useRef(3.5);
    const [inkColor, setInkColor] = useState('#0f172a');
    const [strokeWidth, setStrokeWidth] = useState(3.5);
    const [smoothing, setSmoothing] = useState(2);
    const [hasStroke, setHasStroke] = useState(false);

    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas) {
            return;
        }
        const ratio = Math.max(window.devicePixelRatio || 1, 2);
        const cssWidth = canvas.clientWidth || 440;
        canvas.width = Math.round(cssWidth * ratio);
        canvas.height = Math.round(height * ratio);

        const ctx = canvas.getContext('2d');
        if (ctx) {
            ctx.scale(ratio, ratio);
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.lineWidth = strokeWidthRef.current;
            ctx.strokeStyle = inkColorRef.current;
        }
    }, [height]);

    useEffect(() => {
        inkColorRef.current = inkColor;
        const ctx = canvasRef.current?.getContext('2d');
        if (ctx) {
            ctx.strokeStyle = inkColor;
        }
    }, [inkColor]);

    useEffect(() => {
        strokeWidthRef.current = strokeWidth;
        const ctx = canvasRef.current?.getContext('2d');
        if (ctx) {
            ctx.lineWidth = strokeWidth;
        }
    }, [strokeWidth]);

    const pointFromEvent = (event: PointerEvent<HTMLCanvasElement>) => {
        const rect = event.currentTarget.getBoundingClientRect();

        return {
            x: event.clientX - rect.left,
            y: event.clientY - rect.top,
        };
    };

    const handlePointerDown = (event: PointerEvent<HTMLCanvasElement>) => {
        event.preventDefault();
        const canvas = canvasRef.current;
        const ctx = canvas?.getContext('2d');
        if (!canvas || !ctx) {
            return;
        }

        canvas.setPointerCapture(event.pointerId);
        const pt = pointFromEvent(event);
        drawingRef.current = true;
        lastPointRef.current = pt;
        filteredPointRef.current = pt;

        ctx.strokeStyle = inkColor;
        ctx.fillStyle = inkColor;
        ctx.lineWidth = strokeWidth;
        ctx.beginPath();
        ctx.arc(pt.x, pt.y, strokeWidth / 2, 0, Math.PI * 2);
        ctx.fill();
        ctx.beginPath();
        ctx.moveTo(pt.x, pt.y);
    };

    const handlePointerMove = (event: PointerEvent<HTMLCanvasElement>) => {
        if (!drawingRef.current || !lastPointRef.current) {
            return;
        }
        const ctx = canvasRef.current?.getContext('2d');
        if (!ctx) {
            return;
        }

        const raw = pointFromEvent(event);
        const prev = lastPointRef.current;

        if (smoothing === 0) {
            ctx.lineTo(raw.x, raw.y);
            ctx.stroke();
            ctx.beginPath();
            ctx.moveTo(raw.x, raw.y);
            lastPointRef.current = raw;
            filteredPointRef.current = raw;
        } else {
            const minStep = smoothing * 1.1;
            if (Math.hypot(raw.x - prev.x, raw.y - prev.y) < minStep) {
                return;
            }
            // Terapkan low-pass smoothing sebelum kurva kuadratik agar goresan lebih halus sesuai level slider.
            const alpha = 1 / (1 + smoothing * 0.45);
            const anchor = filteredPointRef.current ?? prev;
            const next = {
                x: anchor.x + (raw.x - anchor.x) * alpha,
                y: anchor.y + (raw.y - anchor.y) * alpha,
            };
            const midX = (prev.x + next.x) / 2;
            const midY = (prev.y + next.y) / 2;
            ctx.quadraticCurveTo(prev.x, prev.y, midX, midY);
            ctx.stroke();
            ctx.beginPath();
            ctx.moveTo(midX, midY);
            lastPointRef.current = next;
            filteredPointRef.current = next;
        }

        if (!hasStroke) {
            setHasStroke(true);
        }
    };

    const finishStroke = (event: PointerEvent<HTMLCanvasElement>) => {
        if (!drawingRef.current) {
            return;
        }
        drawingRef.current = false;
        const canvas = canvasRef.current;
        if (canvas?.hasPointerCapture(event.pointerId)) {
            canvas.releasePointerCapture(event.pointerId);
        }
        if (canvas && lastPointRef.current) {
            const ctx = canvas.getContext('2d');
            if (ctx) {
                ctx.lineTo(lastPointRef.current.x, lastPointRef.current.y);
                ctx.stroke();
            }
            setHasStroke(true);
            onChange(exportTrimmedPng(canvas));
        }
        lastPointRef.current = null;
        filteredPointRef.current = null;
    };

    const clear = () => {
        const canvas = canvasRef.current;
        const ctx = canvas?.getContext('2d');
        if (!canvas || !ctx) {
            return;
        }
        ctx.save();
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.restore();
        setHasStroke(false);
        onChange(null);
    };

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Label>{label}</Label>
                <div className="flex items-center gap-1.5">
                    {INK_COLORS.map((color) => (
                        <button
                            key={color.value}
                            type="button"
                            onClick={() => setInkColor(color.value)}
                            aria-label={`Warna ${color.label}`}
                            title={color.label}
                            className={`flex items-center gap-1 rounded-md border px-2 py-1 text-xs transition ${
                                inkColor === color.value ? 'border-primary bg-primary/10 font-medium' : 'border-border hover:bg-muted'
                            }`}
                        >
                            <span className="size-2.5 rounded-full" style={{ backgroundColor: color.value }} />
                            {color.label}
                        </button>
                    ))}
                    <Button type="button" variant="outline" size="sm" className="h-7 px-2 text-xs" onClick={clear} disabled={!hasStroke}>
                        <RotateCcw className="size-3.5" /> Ulangi / Hapus
                    </Button>
                </div>
            </div>
            <div className="bg-background relative rounded-lg border border-dashed">
                <canvas
                    ref={canvasRef}
                    style={{ height: `${height}px` }}
                    className="block w-full cursor-crosshair touch-none rounded-lg"
                    onPointerDown={handlePointerDown}
                    onPointerMove={handlePointerMove}
                    onPointerUp={finishStroke}
                    onPointerCancel={finishStroke}
                />
                {!hasStroke && (
                    <span className="text-muted-foreground pointer-events-none absolute inset-0 flex items-center justify-center text-xs">
                        Gambar tanda tangan langsung di area ini (mouse / sentuh / stylus)
                    </span>
                )}
            </div>
            <div className="bg-muted/30 grid gap-3 rounded-lg border px-3 py-2.5 sm:grid-cols-2">
                <div className="grid gap-1">
                    <div className="flex items-center justify-between text-xs">
                        <label htmlFor={strokeWidthId} className="font-medium">
                            Ketebalan Garis
                        </label>
                        <span className="text-muted-foreground tabular-nums">{strokeWidth.toFixed(1)} px</span>
                    </div>
                    <input
                        id={strokeWidthId}
                        type="range"
                        min={1}
                        max={8}
                        step={0.5}
                        value={strokeWidth}
                        onChange={(e) => setStrokeWidth(Number(e.target.value))}
                        className="accent-primary h-2 w-full cursor-pointer"
                    />
                </div>
                <div className="grid gap-1">
                    <div className="flex items-center justify-between text-xs">
                        <label htmlFor={smoothingId} className="font-medium">
                            Kehalusan Tanda Tangan
                        </label>
                        <span className="text-muted-foreground tabular-nums">{smoothing}</span>
                    </div>
                    <input
                        id={smoothingId}
                        type="range"
                        min={0}
                        max={5}
                        step={1}
                        value={smoothing}
                        onChange={(e) => setSmoothing(Number(e.target.value))}
                        className="accent-primary h-2 w-full cursor-pointer"
                    />
                </div>
            </div>
        </div>
    );
}
