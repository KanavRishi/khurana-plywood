import type { Metadata } from "next";
import { AdminApp } from "@/components/admin/app";
export const metadata: Metadata = { title: { absolute: "Admin | Khurana Plywood" }, robots: { index: false, follow: false } };
/** The panel lives in the layout, so moving between screens keeps it, and its messages, in place. */
export default function AdminLayout() { return <AdminApp />; }
