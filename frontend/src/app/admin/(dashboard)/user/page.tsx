import { userServerService } from '@/services/server/user.server';
import UserClient from '@/components/admin/user/UserClient';
import { redirect } from 'next/navigation';

export default async function ManageUserPage({ searchParams }: { searchParams: Promise<{ page?: string; search?: string; type?: string }> }) {
  const params = await searchParams;
  const page = parseInt(params.page || "1");
  const search = params.search || "";
  const type = params.type || "";
  
  try {
    const users = await userServerService.getUsers(page, search, type);
    return <UserClient data={users} />;
  } catch (error: any) {
    if (error?.message?.includes('Unauthenticated') || error?.message?.includes('Unauthorized')) {
      redirect('/admin/login');
    }
    throw error;
  }
}
