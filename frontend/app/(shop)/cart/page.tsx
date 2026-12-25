import type { Metadata } from "next";
import { serverT } from "@/lib/server";
import { CartView } from "@/components/cart";
export async function generateMetadata(): Promise<Metadata> { return { title: (await serverT())("cart"), robots: { index: false } }; }
export default function Page() { return <CartView />; }
