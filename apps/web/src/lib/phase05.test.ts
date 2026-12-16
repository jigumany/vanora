import { describe, expect, it } from 'vitest';
import { formatBookingMoney, phase05ApiPaths } from '@/components/phase05-workspace';

describe('Phase 05 booking UI contracts', () => {
  it('formats explicit minor unit currency and safely handles absent totals', () => {
    expect(formatBookingMoney(125050, 'GBP')).toContain('1,250.50');
    expect(formatBookingMoney(undefined)).toBe('—');
  }, 15_000);

  it('builds organisation scoped paths and encodes public identifiers', () => {
    expect(phase05ApiPaths('org/1', 'booking 2')).toEqual({
      bookings: '/organisations/org%2F1/bookings',
      schedule: '/organisations/org%2F1/bookings/booking%202/schedule',
      allocation: '/organisations/org%2F1/bookings/booking%202/allocate',
      customer: '/customer/bookings',
      driver: '/driver/jobs',
    });
  });
});
