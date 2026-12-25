"use client";
import { useState } from "react";
import { ApiError } from "@/lib/api";

/** Runs one submission at a time and keeps its errors. */
export function useSubmit() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [fields, setFields] = useState<Record<string, string>>({});
  const run = async (fn: () => Promise<void>) => {
    if (busy) return;
    setBusy(true); setError(""); setFields({});
    try { await fn(); }
    catch (e) { const x = e as ApiError; setFields(x.fields ?? {}); setError(x.message); }
    finally { setBusy(false); }
  };
  return { busy, error, fields, run, setError };
}
