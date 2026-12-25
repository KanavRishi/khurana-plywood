import { serverT } from "@/lib/server";
import { Bulk } from "@/components/misc";
export async function generateMetadata() { return { title: (await serverT())("bulkOrder") }; }
export default function Page() { return <Bulk />; }
