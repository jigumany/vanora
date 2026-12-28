import { AuthForm } from '@/components/AuthForm';
import { PublicAuthLayout } from '@/components/public-auth-layout';

export default function LoginPage() {
  return <PublicAuthLayout showSiteChrome={false}><AuthForm mode="login" /></PublicAuthLayout>;
}
