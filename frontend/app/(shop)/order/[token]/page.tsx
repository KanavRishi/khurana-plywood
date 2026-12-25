import type { Metadata } from "next";
import { OrderView } from "@/components/order";
import { sget } from "@/lib/server";
export const metadata: Metadata = { title: "Order", robots: { index: false }, referrer: "no-referrer" };
export default async function Page({ params, searchParams }: { params: Promise<{ token: string }>; searchParams: Promise<{ new?: string }> }) {
  const { order } = await sget<{ order: any }>(`/orders/${encodeURIComponent((await params).token)}`);
  return <OrderView initial={order} fresh={(await searchParams).new === "1"} />;
}
