/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    ATTACHMENT_ERRORS,
    addAttachments,
    formatFileSize,
} from '../../resources/js/lib/message-attachments.ts';

const MB = 1024 * 1024;
const file = (name, size = 1024) => ({ name, size });

describe('addAttachments', () => {
    it('adds several photos at a time, whatever the case of the extension', () => {
        const result = addAttachments(
            [file('a.png')],
            [file('Site.JPG'), file('b.webp'), file('c.jpeg')],
        );

        assert.deepEqual(
            result.files.map((item) => item.name),
            ['a.png', 'Site.JPG', 'b.webp', 'c.jpeg'],
        );
        assert.equal(result.error, null);
    });

    it('adds videos with photos, several at a time', () => {
        const result = addAttachments(
            [file('a.png')],
            [file('Walkthrough.MP4'), file('corner.mov'), file('edge.webm')],
        );

        assert.deepEqual(
            result.files.map((item) => item.name),
            ['a.png', 'Walkthrough.MP4', 'corner.mov', 'edge.webm'],
        );
        assert.equal(result.error, null);
    });

    it('adds a PDF or Word file on its own', () => {
        for (const name of ['plan.pdf', 'Quote.DOCX']) {
            const result = addAttachments([], [file(name)]);

            assert.deepEqual(
                result.files.map((item) => item.name),
                [name],
            );
            assert.equal(result.error, null);
        }
    });

    it('sends a PDF or Word file one at a time, never with other files', () => {
        const documents = addAttachments(
            [],
            [file('plan.pdf'), file('Quote.docx')],
        );
        assert.deepEqual(
            documents.files.map((item) => item.name),
            ['plan.pdf'],
        );
        assert.equal(documents.error, ATTACHMENT_ERRORS.document);

        const withPhotos = addAttachments(
            [],
            [file('site.jpg'), file('plan.pdf'), file('edge.png')],
        );
        assert.deepEqual(
            withPhotos.files.map((item) => item.name),
            ['site.jpg', 'edge.png'],
        );
        assert.equal(withPhotos.error, ATTACHMENT_ERRORS.document);

        const afterDocument = addAttachments(
            [file('plan.pdf')],
            [file('site.jpg')],
        );
        assert.deepEqual(
            afterDocument.files.map((item) => item.name),
            ['plan.pdf'],
        );
        assert.equal(afterDocument.error, ATTACHMENT_ERRORS.document);
    });

    it('leaves out a type it does not take, and keeps the rest', () => {
        const result = addAttachments(
            [],
            [file('notes.html'), file('plan.pdf'), file('noext')],
        );

        assert.deepEqual(
            result.files.map((item) => item.name),
            ['plan.pdf'],
        );
        assert.equal(result.error, ATTACHMENT_ERRORS.type);
    });

    it('leaves out a file over 50 MB', () => {
        const result = addAttachments([], [file('big.pdf', 50 * MB + 1)]);

        assert.deepEqual(result.files, []);
        assert.equal(result.error, ATTACHMENT_ERRORS.fileSize);
    });

    it('stops at 5 files', () => {
        const current = [1, 2, 3, 4].map((n) => file(`${n}.png`));
        const result = addAttachments(current, [file('5.png'), file('6.png')]);

        assert.equal(result.files.length, 5);
        assert.equal(result.error, ATTACHMENT_ERRORS.count);
    });

    it('stops before the files together pass 50 MB', () => {
        const result = addAttachments(
            [file('a.jpg', 30 * MB)],
            [file('b.jpg', 20 * MB), file('c.jpg', MB)],
        );

        assert.deepEqual(
            result.files.map((item) => item.name),
            ['a.jpg', 'b.jpg'],
        );
        assert.equal(result.error, ATTACHMENT_ERRORS.totalSize);
    });

    it('reports the first reason when several files are refused', () => {
        const result = addAttachments(
            [],
            [file('a.exe'), file('b.pdf', 51 * MB)],
        );

        assert.equal(result.error, ATTACHMENT_ERRORS.type);
    });
});

describe('formatFileSize', () => {
    it('reads as bytes, kilobytes or megabytes', () => {
        assert.equal(formatFileSize(850), '850 B');
        assert.equal(formatFileSize(120 * 1024), '120 KB');
        assert.equal(formatFileSize(2.44 * MB), '2.4 MB');
    });
});
