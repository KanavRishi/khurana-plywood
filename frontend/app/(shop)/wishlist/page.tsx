import { serverT } from "@/lib/server";
import { Wishlist } from "@/components/misc";
export async function generateMetadata() { return { title: (await serverT())("wishlist"), robots: { index: false } }; }
export default function Page() { return <Wishlist />; }
