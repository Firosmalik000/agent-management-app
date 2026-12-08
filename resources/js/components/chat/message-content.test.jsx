import { describe, expect, test } from 'bun:test';
import { renderToStaticMarkup } from 'react-dom/server';
import { MessageContent } from './message-content';

describe('safe chat Markdown', () => {
    test('renders headings and highlighted fenced code with copy controls', () => {
        const html = renderToStaticMarkup(<MessageContent content={'# Answer\n\n```python\nprint("MERIDIAN-42")\n```'} />);
        expect(html).toContain('<h1>Answer</h1>');
        expect(html).toContain('language-python');
        expect(html).toContain('hljs-string');
        expect(html).toContain('Copy code');
    });
    test('does not render raw HTML, executable URLs or remote images', () => {
        const html = renderToStaticMarkup(<MessageContent content={'<script>alert(1)</script>\n\n[click](javascript:alert)\n\n![private](https://example.test/tracking.png)'} />);
        expect(html).not.toContain('<script');
        expect(html).not.toContain('href="javascript:');
        expect(html).not.toContain('<img');
    });
});
