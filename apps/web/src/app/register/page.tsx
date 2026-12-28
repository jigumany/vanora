import { AuthForm } from '@/components/AuthForm';
import { PublicAuthLayout } from '@/components/public-auth-layout';

export default function RegisterPage() {
  return <PublicAuthLayout><AuthForm mode="register" /></PublicAuthLayout>;
}
