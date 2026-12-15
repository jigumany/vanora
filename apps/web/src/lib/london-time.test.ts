import { describe, expect, it } from 'vitest';
import { londonDateTimeToIso } from './london-time';

describe('London local date and time conversion', () => {
  it('uses the winter UTC offset', () => {
    expect(londonDateTimeToIso('2027-01-15T10:00')).toBe('2027-01-15T10:00:00.000Z');
  });

  it('uses the summer UTC offset', () => {
    expect(londonDateTimeToIso('2027-07-15T10:00')).toBe('2027-07-15T09:00:00.000Z');
  });

  it('rejects a local time skipped by the spring clock change', () => {
    expect(() => londonDateTimeToIso('2027-03-28T01:30')).toThrow('UK clocks change');
  });

  it('chooses the standard-time occurrence for an ambiguous autumn time', () => {
    expect(londonDateTimeToIso('2027-10-31T01:30')).toBe('2027-10-31T01:30:00.000Z');
  });
});
