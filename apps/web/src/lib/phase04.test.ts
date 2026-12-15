import { describe, expect, it } from 'vitest';
import { validateQuoteInventory, type QuoteInventoryInput } from './phase04';

const item: QuoteInventoryInput = {
  name: 'Bookcase', quantity: 1, length_mm: null, width_mm: null, height_mm: null, weight_grams: null, contains_prohibited_goods: false,
};

describe('Phase 04 customer inventory validation', () => {
  it('allows unknown estimates and validates a complete quantity', () => {
    expect(validateQuoteInventory([item])).toBeNull();
  });

  it('rejects invalid quantity, excessive measurements and prohibited goods', () => {
    expect(validateQuoteInventory([{ ...item, quantity: 0 }])).toContain('quantity');
    expect(validateQuoteInventory([{ ...item, length_mm: 100_001 }])).toContain('length');
    expect(validateQuoteInventory([{ ...item, contains_prohibited_goods: true }])).toContain('transport policy');
  });

  it('bounds the customer wizard item count', () => {
    expect(validateQuoteInventory([])).toContain('between 1 and 30');
    expect(validateQuoteInventory(Array.from({ length: 31 }, (_, index) => ({ ...item, name: `Item ${index}` })))).toContain('between 1 and 30');
  });
});
