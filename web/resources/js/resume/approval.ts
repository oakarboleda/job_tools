/** Explicit accepted approval values. Everything else fails closed. */
const APPROVED_VALUES = new Set([
  "yes",
  "approved",
  // Google Sheets checkbox columns often export as "TRUE"/"true".
  "true",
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

export function requireApproved(value: string | undefined | null, label: string): void {
  if (!isApproved(value)) {
    throw new Error(`${label} is not approved.`);
  }
}
