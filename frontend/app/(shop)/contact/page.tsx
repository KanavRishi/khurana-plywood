import { alternates, serverT } from "@/lib/server";
import { Contact } from "@/components/misc";
export async function generateMetadata() { return { title: (await serverT())("contact"), alternates: await alternates("/contact") }; }
export default function Page() { return <Contact />; }
