/** A kind of piece a client saves, as the hearts and folders name it. */
export type SavedPieceKind = 'stone' | 'furniture';

/** A saved piece, by kind and slug. */
export type SavedPiece = { kind: SavedPieceKind; slug: string };

/**
 * One of a client's folders as its tile shows it: how many pieces it holds,
 * the pictures of its latest pieces for its cover and, in the "Save to"
 * sheet, whether the piece just saved is in it.
 */
export type SavedFolderTile = {
    id: number;
    name: string;
    count: number;
    covers: string[];
    hasPiece: boolean;
};
