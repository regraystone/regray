import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import type { QuotationPreview } from '@/types/assistant';

GlobalWorkerOptions.workerSrc = workerUrl;

/** The template's page, in points (US Letter). */
export const PAGE_WIDTH = 612;
export const PAGE_HEIGHT = 792;

const MAX_WIDTH = 880;

type Shown = { images: string[]; preview: QuotationPreview };

const bytes = (base64: string) =>
    Uint8Array.from(atob(base64), (char) => char.charCodeAt(0));

const release = (images: string[]) =>
    images.forEach((url) => URL.revokeObjectURL(url));

/**
 * The letter's PDF, page under page, drawn with pdf.js at the width there is
 * (up to MAX_WIDTH), with `overlay` over each page at the same scale (CSS
 * pixels per point). A new preview takes the place of the last only once all
 * its pages are drawn, and its fields come with it, so what can be clicked
 * always matches the pages shown.
 */
export default function LetterPages({
    preview,
    overlay,
}: {
    preview: QuotationPreview | null;
    overlay: (
        page: number,
        scale: number,
        preview: QuotationPreview,
    ) => ReactNode;
}) {
    const container = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(0);
    const [shown, setShown] = useState<Shown | null>(null);
    const latest = useRef<string[]>([]);

    useEffect(() => {
        const element = container.current;

        if (element === null) {
            return;
        }

        // In steps of 20px, so dragging the window does not draw the pages at every pixel.
        const observer = new ResizeObserver(([entry]) =>
            setWidth(
                Math.floor(Math.min(entry.contentRect.width, MAX_WIDTH) / 20) *
                    20,
            ),
        );
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    useEffect(() => () => release(latest.current), []);

    useEffect(() => {
        if (preview === null || width === 0) {
            return;
        }

        let cancelled = false;
        const images: string[] = [];
        const task = getDocument({ data: bytes(preview.pdf) });
        const ratio = Math.min(window.devicePixelRatio || 1, 2);

        const draw = async () => {
            const document_ = await task.promise;

            for (let number = 1; number <= document_.numPages; number++) {
                const page = await document_.getPage(number);
                const viewport = page.getViewport({
                    scale: (width / PAGE_WIDTH) * ratio,
                });
                const canvas = document.createElement('canvas');
                canvas.width = Math.ceil(viewport.width);
                canvas.height = Math.ceil(viewport.height);
                await page.render({ canvas, viewport }).promise;
                const blob = await new Promise<Blob | null>((resolve) =>
                    canvas.toBlob(resolve, 'image/png'),
                );

                if (blob !== null) {
                    images.push(URL.createObjectURL(blob));
                }
            }

            if (cancelled) {
                release(images);

                return;
            }

            release(latest.current);
            latest.current = images;
            setShown({ images, preview });
        };

        draw().catch(() => release(images));

        return () => {
            cancelled = true;
            task.destroy().catch(() => undefined);
        };
    }, [preview, width]);

    const scale = width / PAGE_WIDTH;

    return (
        <div ref={container} className="w-full">
            {shown === null ? (
                <div
                    className="mx-auto animate-pulse rounded-sm bg-secondary"
                    style={{ width, height: PAGE_HEIGHT * scale }}
                    aria-label="Drawing the letter"
                />
            ) : (
                <div className="mx-auto flex flex-col gap-6" style={{ width }}>
                    {shown.images.map((src, page) => (
                        <div
                            key={page}
                            className="relative bg-white shadow-md ring-1 ring-black/10"
                            style={{ width, height: PAGE_HEIGHT * scale }}
                        >
                            <img
                                src={src}
                                alt={`Page ${page + 1} of ${shown.images.length} of the quotation letter`}
                                className="absolute inset-0 size-full select-none"
                                draggable={false}
                            />
                            <div className="absolute inset-0">
                                {overlay(page, scale, shown.preview)}
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
