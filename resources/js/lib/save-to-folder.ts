import { useSyncExternalStore } from 'react';
import type { SavedPiece } from '@/types/saved';

/*
 * Which piece the "Save to" sheet is open for, if any. A heart that saves a
 * piece opens it (hooks/use-saved-stones.ts); the sheet, drawn once by the
 * workspace layout, reads it. Outside React state so any heart on any page
 * can open the one sheet.
 */
let current: SavedPiece | null = null;
const listeners = new Set<() => void>();

const emit = (): void => listeners.forEach((listener) => listener());

const subscribe = (listener: () => void): (() => void) => {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
};

/** Opens the sheet for a piece just saved. */
export const openSaveTo = (piece: SavedPiece): void => {
    current = piece;
    emit();
};

/** Closes the sheet; with a piece named, only if it is open for that piece (one unsaved again). */
export const closeSaveTo = (piece?: SavedPiece): void => {
    if (
        piece !== undefined &&
        (current?.kind !== piece.kind || current.slug !== piece.slug)
    ) {
        return;
    }

    current = null;
    emit();
};

/** The piece the sheet is open for, or null when it is closed. */
export const useSaveToPiece = (): SavedPiece | null =>
    useSyncExternalStore(
        subscribe,
        () => current,
        () => null,
    );
