import { Folder } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * A folder's cover, as Pinterest draws a board's: its latest piece large on
 * the left and the two before it stacked on the right, with a quiet folder
 * where there is no picture yet.
 */
const FolderCover = ({
    covers,
    className,
}: {
    covers: string[];
    className?: string;
}) => {
    const [first, second, third] = covers;
    const picture = (src: string | undefined, extra = '') =>
        src === undefined ? (
            <div className={cn('bg-muted', extra)} />
        ) : (
            <img
                src={src}
                alt=""
                loading="lazy"
                decoding="async"
                className={cn('h-full w-full object-cover', extra)}
            />
        );

    return (
        <div
            className={cn(
                'grid aspect-[3/2] w-full grid-cols-3 grid-rows-2 gap-0.5 overflow-hidden rounded-md bg-muted',
                className,
            )}
        >
            {first === undefined ? (
                <div className="col-span-3 row-span-2 grid place-items-center text-secondary-foreground">
                    <Folder className="size-8" strokeWidth={1.5} aria-hidden />
                </div>
            ) : (
                <>
                    <div className="col-span-2 row-span-2">
                        {picture(first)}
                    </div>
                    {picture(second)}
                    {picture(third)}
                </>
            )}
        </div>
    );
};

export default FolderCover;
