import type { Metadata } from "next";
import { serverT } from "@/lib/server";
import { Checkout } from "@/components/checkout";
export async function generateMetadata(): Promise<Metadata> { return { title: (await serverT())("checkout"), robots: { index: false } }; }
export default function Page() { return <Checkout />; }
