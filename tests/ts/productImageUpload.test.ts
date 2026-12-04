import { describe, expect, it } from 'vitest';
import {
  MAX_PRODUCT_IMAGE_BYTES,
  validateProductImageFile,
} from '../../resources/ts/pages/supplierDashboard.js';

describe('validateProductImageFile', () => {
  it('accepts supported image MIME types within the size limit', () => {
    expect(validateProductImageFile({ type: 'image/png', size: 1024 })).toBeNull();
    expect(validateProductImageFile({ type: 'image/jpeg', size: 2048 })).toBeNull();
    expect(validateProductImageFile({ type: 'image/webp', size: 4096 })).toBeNull();
    expect(validateProductImageFile({ type: 'image/gif', size: 512 })).toBeNull();
  });

  it('rejects empty files', () => {
    expect(validateProductImageFile({ type: 'image/png', size: 0 })).toContain('empty');
  });

  it('rejects files larger than 5 MB', () => {
    expect(
      validateProductImageFile({ type: 'image/png', size: MAX_PRODUCT_IMAGE_BYTES + 1 })
    ).toContain('5 MB');
  });

  it('rejects unsupported file types such as SVG or PDF', () => {
    expect(validateProductImageFile({ type: 'image/svg+xml', size: 1024 })).toContain(
      'Unsupported image format'
    );
    expect(validateProductImageFile({ type: 'application/pdf', size: 1024 })).toContain(
      'Unsupported image format'
    );
  });
});
