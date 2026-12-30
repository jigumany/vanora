import { ImageResponse } from 'next/og';

export const size = { width: 64, height: 64 };
export const contentType = 'image/png';

export default function Icon() {
  return new ImageResponse(
    <div style={{
      display: 'flex', width: '100%', height: '100%', alignItems: 'center', justifyContent: 'center',
      borderRadius: 15, background: '#1800ff', color: '#ffffff', fontFamily: 'Arial, sans-serif',
      fontSize: 48, fontWeight: 900, letterSpacing: -5, position: 'relative',
    }}>
      V
      <div style={{ position: 'absolute', right: 9, bottom: 9, width: 10, height: 10, borderRadius: 3, background: '#ccff00' }} />
    </div>,
    size,
  );
}
