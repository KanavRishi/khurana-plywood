import type { Metadata } from "next";
import { QuoteView } from "@/components/trade";
import { sget } from "@/lib/server";
export const metadata: Metadata = { title: "Quotation", robots: { index: false }, referrer: "no-referrer" };
export default async function Page({ params }: { params: Promise<{ token: string }> }) { const { token } = await params; return <QuoteView token={token} initial={(await sget<{ quote: any }>(`/quotes/${encodeURIComponent(token)}`)).quote} />; }
