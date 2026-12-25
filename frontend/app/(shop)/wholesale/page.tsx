import { alternates, serverT } from "@/lib/server";
import { Wholesale } from "@/components/trade";
export async function generateMetadata() { const t = await serverT(); return { title: t("wholesale"), description: t("tradePageBody"), alternates: await alternates("/wholesale") }; }
export default function Page() { return <Wholesale />; }
