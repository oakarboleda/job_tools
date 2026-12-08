const chicagoFormatter = new Intl.DateTimeFormat("en-CA", {
  timeZone: "America/Chicago",
  year: "numeric",
  month: "2-digit",
  day: "2-digit",
});

/** Returns YYYY-MM-DD in America/Chicago. */
export function chicagoDateParts(date: Date = new Date()): { year: string; month: string; day: string; ymd: string } {
  const parts = chicagoFormatter.formatToParts(date);
  const year = parts.find((part) => part.type === "year")?.value;
  const month = parts.find((part) => part.type === "month")?.value;
  const day = parts.find((part) => part.type === "day")?.value;
  if (!year || !month || !day) throw new Error("Could not resolve America/Chicago date.");
  return { year, month, day, ymd: `${year}-${month}-${day}` };
}

/** Readable label: vYYYY.MM.DD.N */
export function formatVersionLabel(ymd: string, sequence: number): string {
  if (!Number.isInteger(sequence) || sequence < 1) {
    throw new Error("Version sequence must be a positive integer.");
  }
  const [year, month, day] = ymd.split("-");
  if (!year || !month || !day) throw new Error("Version date must be YYYY-MM-DD.");
  return `v${year}.${month}.${day}.${sequence}`;
}

/**
 * Next sequence for same-day labels already used.
 * Existing labels may collide across devices; generationId remains authoritative.
 */
export function nextVersionSequence(existingLabels: readonly string[], ymd: string): number {
  const prefix = formatVersionLabel(ymd, 1).replace(/\.1$/, ".");
  let max = 0;
  for (const label of existingLabels) {
    if (!label.startsWith(prefix)) continue;
    const suffix = label.slice(prefix.length);
    const n = Number(suffix);
    if (Number.isInteger(n) && n > max) max = n;
  }
  return max + 1;
}

export function createGenerationId(): string {
  return crypto.randomUUID();
}

export function buildResumeDocumentName(company: string, title: string, versionLabel: string): string {
  const safeCompany = company.trim() || "Company";
  const safeTitle = title.trim() || "Role";
  return `${safeCompany} — ${safeTitle} — ${versionLabel}`;
}
