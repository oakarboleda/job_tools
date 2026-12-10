/** Explicit accepted approval values. Everything else fails closed. */
const APPROVED_VALUES = new Set([
  "yes",
  "approved",
  // Google Sheets checkbox columns often export as "TRUE"/"true".
  "true",
]);

/** Status values that keep a row in the library but hide it from résumé prep. */
const HIDDEN_VALUES = new Set([
  "hidden",
  "hide",
  "archived",
  "do not use",
  "dont use",
  "don't use",
]);

/**
 * Fail-closed approval check.
 * "Review", "Draft", "Source-supported", "Approval pending", "Not approved",
 * "false", and empty never pass.
 */
export function isApproved(value: string | undefined | null): boolean {
  if (value == null) return false;
  const normalized = value.trim().toLowerCase();
  if (!normalized) return false;
  return APPROVED_VALUES.has(normalized);
}

/** True when the row should stay stored but stay out of résumé selection. */
export function isHidden(value: string | undefined | null): boolean {
  if (value == null) return false;
  const normalized = value.trim().toLowerCase();
  if (!normalized) return false;
  return HIDDEN_VALUES.has(normalized);
}

export function requireApproved(value: string | undefined | null, label: string): void {
  if (!isApproved(value)) {
    throw new Error(`${label} is not approved.`);
  }
}
