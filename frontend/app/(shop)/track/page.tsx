import { serverT } from "@/lib/server";
import { Track } from "@/components/misc";
export async function generateMetadata() { return { title: (await serverT())("trackOrder") }; }
export default function Page() { return <Track />; }
