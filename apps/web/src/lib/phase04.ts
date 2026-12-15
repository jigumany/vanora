export type QuoteInventoryInput = {
  name: string;
  quantity: number;
  length_mm: number | null;
  width_mm: number | null;
  height_mm: number | null;
  weight_grams: number | null;
  contains_prohibited_goods: boolean;
};

export function validateQuoteInventory(items: readonly QuoteInventoryInput[]): string | null {
  if (items.length < 1 || items.length > 30) return 'Add between 1 and 30 inventory items.';
  for (const [index, item] of items.entries()) {
    if (!item.name.trim()) return `Enter a name for item ${index + 1}.`;
    if (!Number.isSafeInteger(item.quantity) || item.quantity < 1 || item.quantity > 10_000) return `Enter a quantity from 1 to 10,000 for item ${index + 1}.`;
    for (const [label, value] of [['length', item.length_mm], ['width', item.width_mm], ['height', item.height_mm]] as const) {
      if (value !== null && (!Number.isSafeInteger(value) || value < 1 || value > 100_000)) return `Enter a valid ${label} measurement for item ${index + 1}.`;
    }
    if (item.weight_grams !== null && (!Number.isSafeInteger(item.weight_grams) || item.weight_grams < 1 || item.weight_grams > 100_000_000)) {
      return `Enter a valid weight for item ${index + 1}.`;
    }
    if (item.contains_prohibited_goods) return `Item ${index + 1} is outside the transport policy.`;
  }
  return null;
}
