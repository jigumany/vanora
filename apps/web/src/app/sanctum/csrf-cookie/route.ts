import { NextRequest } from 'next/server';
import { proxyApiRequest } from '@/lib/api-proxy';

export const GET = (request: NextRequest) => proxyApiRequest(request, ['csrf-cookie'], 'sanctum');
