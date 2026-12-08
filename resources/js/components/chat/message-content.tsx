import Markdown from 'react-markdown';
import rehypeHighlight from 'rehype-highlight';
import { Copy } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';

export async function copyText(text: string) {
    try {
        await navigator.clipboard.writeText(text);
        toast.success('Copied to clipboard');
    } catch {
        toast.error('Clipboard unavailable. Select and copy the text manually.');
    }
}

export function MessageContent({ content }: { content: string }) {
    return <div className="chat-markdown min-w-0 break-words text-sm leading-7">
        <Markdown skipHtml rehypePlugins={[[rehypeHighlight, { detect: false, ignoreMissing: true }]]} components={{
            a: ({ children, href }) => <a href={href} target="_blank" rel="noopener noreferrer">{children}</a>,
            img: ({ alt }) => <span className="text-muted-foreground">[Image: {alt || 'External image not loaded'}]</span>,
            pre: ({ children }) => <div data-codeblock className="my-4 overflow-hidden rounded-xl border bg-muted/40">
                <div className="flex items-center justify-between border-b px-3 py-1 text-xs text-muted-foreground">
                    <span>Code</span>
                    <Button variant="ghost" size="sm" onClick={(event) => copyText(event.currentTarget.closest('[data-codeblock]')?.querySelector('code')?.textContent ?? '')}>
                        <Copy aria-hidden="true" className="size-3.5" />Copy code
                    </Button>
                </div>
                <pre className="overflow-x-auto p-4 text-xs leading-6">{children}</pre>
            </div>,
        }}>{content}</Markdown>
    </div>;
}
