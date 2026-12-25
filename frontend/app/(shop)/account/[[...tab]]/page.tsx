import { serverT } from "@/lib/server";
import { Account } from "@/components/account";
export async function generateMetadata() { return { title: (await serverT())("account"), robots: { index: false } }; }
export default async function Page({ params }: { params: Promise<{ tab?: string[] }> }) { return <Account tab={(await params).tab?.[0] ?? "orders"} />; }
