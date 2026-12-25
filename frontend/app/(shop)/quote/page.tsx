import { alternates, serverT } from "@/lib/server";
import { QuoteForm } from "@/components/trade";
export async function generateMetadata() { const t = await serverT(); return { title: t("getQuote"), description: t("quoteBody"), alternates: await alternates("/quote") }; }
export default async function Page({ searchParams }: { searchParams: Promise<{ item?: string }> }) { return <QuoteForm item={(await searchParams).item?.slice(0, 300)} />; }
