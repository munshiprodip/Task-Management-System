import test from 'node:test';
import assert from 'node:assert/strict';
import { formatFileSize, isSupportedPhotoFile } from '../../resources/js/lib/photo-optimizer.js';

test('isSupportedPhotoFile accepts JPG/JPEG/PNG/WebP and rejects documents/video/SVG', () => {
    assert.equal(isSupportedPhotoFile({ name: 'a.jpg', type: 'image/jpeg' }), true);
    assert.equal(isSupportedPhotoFile({ name: 'b.jpeg', type: 'image/jpeg' }), true);
    assert.equal(isSupportedPhotoFile({ name: 'c.png', type: 'image/png' }), true);
    assert.equal(isSupportedPhotoFile({ name: 'd.webp', type: 'image/webp' }), true);

    assert.equal(isSupportedPhotoFile({ name: 'doc.pdf', type: 'application/pdf' }), false);
    assert.equal(isSupportedPhotoFile({ name: 'doc.docx', type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' }), false);
    assert.equal(isSupportedPhotoFile({ name: 'sheet.xlsx', type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), false);
    assert.equal(isSupportedPhotoFile({ name: 'archive.zip', type: 'application/zip' }), false);
    assert.equal(isSupportedPhotoFile({ name: 'clip.mp4', type: 'video/mp4' }), false);
    assert.equal(isSupportedPhotoFile({ name: 'icon.svg', type: 'image/svg+xml' }), false);
});

test('formatFileSize formats bytes, KB, and MB cleanly', () => {
    assert.equal(formatFileSize(0), '0 KB');
    assert.equal(formatFileSize(512), '512 B');
    assert.equal(formatFileSize(184320), '180 KB');
    assert.equal(formatFileSize(1572864), '1.5 MB');
});
