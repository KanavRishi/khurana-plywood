import { serverT } from "@/lib/server";
import { Login } from "@/components/account";
export async function generateMetadata() { return { title: (await serverT())("signIn"), robots: { index: false } }; }
export default async function Page({ searchParams }: { searchParams: Promise<{ next?: string }> }) { const n = (await searchParams).next; return <Login next={n && /^\/(?![\/\\])/.test(n) ? n : undefined} />; }
