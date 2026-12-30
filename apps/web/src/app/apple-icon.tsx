import { ImageResponse } from 'next/og';

export const size = { width: 180, height: 180 };
export const contentType = 'image/png';

export default function AppleIcon() {
  return new ImageResponse(
    <div style={{
      display: 'flex', width: '100%', height: '100%', alignItems: 'center', justifyContent: 'center',
      borderRadius: 42, background: '#1800ff', color: '#ffffff', fontFamily: 'Arial, sans-serif',
      fontSize: 136, fontWeight: 900, letterSpacing: -15, position: 'relative',
    }}>
      V
      <div style={{ position: 'absolute', right: 28, bottom: 28, width: 26, height: 26, borderRadius: 8, background: '#ccff00' }} />
    </div>,
    size,
  );
}
