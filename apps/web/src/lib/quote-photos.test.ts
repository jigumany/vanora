import { describe, expect, it } from 'vitest';
import { mergePhotoSelection } from './quote-photos';

const photo = (name: string, size = 1024, lastModified = 1) => ({ name, size, lastModified });

describe('quote photo selection', () => {
  it('keeps photos from repeated mobile picker opens and removes duplicates', () => {
    const first = photo('sofa.jpg');
    const second = photo('table.jpg');

    expect(mergePhotoSelection([first], [first, second])).toEqual([first, second]);
  });

  it('does not replace selected photos when a later picker batch exceeds the request limit', () => {
    const existing = Array.from({ length: 9 }, (_, index) => photo(`item-${index}.jpg`));

    expect(mergePhotoSelection(existing, [photo('last-a.jpg'), photo('last-b.jpg')])).toBeNull();
  });
});
