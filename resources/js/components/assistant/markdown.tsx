import ReactMarkdown, { type Components } from 'react-markdown';
import remarkGfm from 'remark-gfm';

/**
 * The assistant's reply, written in markdown: headings, lists, tables, quotes
 * and code, drawn in the workspace's own type rather than a prose plugin.
 */
const components: Components = {
    h1: ({ children }) => (
        <h3 className="mt-5 mb-2 text-lg font-bold tracking-[-0.03em] first:mt-0">
            {children}
        </h3>
    ),
    h2: ({ children }) => (
        <h3 className="mt-5 mb-2 text-base font-bold tracking-[-0.02em] first:mt-0">
            {children}
        </h3>
    ),
    h3: ({ children }) => (
        <h4 className="mt-4 mb-1.5 text-sm font-bold first:mt-0">{children}</h4>
    ),
    p: ({ children }) => (
        <p className="my-2.5 leading-relaxed first:mt-0 last:mb-0">
            {children}
        </p>
    ),
    ul: ({ children }) => (
        <ul className="my-2.5 list-disc space-y-1.5 pl-5 marker:text-secondary-foreground">
            {children}
        </ul>
    ),
    ol: ({ children }) => (
        <ol className="my-2.5 list-decimal space-y-1.5 pl-5 marker:text-secondary-foreground">
            {children}
        </ol>
    ),
    li: ({ children }) => <li className="pl-1 leading-relaxed">{children}</li>,
    strong: ({ children }) => <strong className="font-bold">{children}</strong>,
    a: ({ children, href }) => (
        <a
            href={href}
            target="_blank"
            rel="noreferrer"
            className="font-semibold underline underline-offset-2"
        >
            {children}
        </a>
    ),
    blockquote: ({ children }) => (
        <blockquote className="my-3 border-l-2 border-primary bg-secondary/60 py-2 pr-3 pl-4 [&>p]:my-1">
            {children}
        </blockquote>
    ),
    code: ({ children, className }) =>
        className ? (
            <code className={className}>{children}</code>
        ) : (
            <code className="rounded-sm bg-secondary px-1 py-0.5 font-mono text-[0.8125rem]">
                {children}
            </code>
        ),
    pre: ({ children }) => (
        <pre className="my-3 overflow-x-auto rounded-md border border-sidebar-border bg-secondary/60 p-3 font-mono text-[0.8125rem]">
            {children}
        </pre>
    ),
    table: ({ children }) => (
        <div className="my-3 overflow-x-auto rounded-md border border-sidebar-border">
            <table className="w-full border-collapse text-[0.8125rem]">
                {children}
            </table>
        </div>
    ),
    thead: ({ children }) => (
        <thead className="bg-secondary/60">{children}</thead>
    ),
    th: ({ children, style }) => (
        <th
            style={style}
            className="border-b border-sidebar-border px-3 py-2 text-left font-bold whitespace-nowrap"
        >
            {children}
        </th>
    ),
    td: ({ children, style }) => (
        <td
            style={style}
            className="border-b border-sidebar-border px-3 py-2 whitespace-nowrap [tr:last-child_&]:border-b-0"
        >
            {children}
        </td>
    ),
    hr: () => <hr className="my-4 border-sidebar-border" />,
};

const Markdown = ({ text }: { text: string }) => (
    <div className="text-sm break-words text-foreground">
        <ReactMarkdown remarkPlugins={[remarkGfm]} components={components}>
            {text}
        </ReactMarkdown>
    </div>
);

export default Markdown;
