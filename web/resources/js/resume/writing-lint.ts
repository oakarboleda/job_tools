import { antiSlopCorpus, type AntiSlopRule, type AntiSlopSeverity } from "./anti-slop-data";

export interface WritingHit {
  id: string;
  pattern: string;
  category: string;
  severity: AntiSlopSeverity;
  match: string;
  index: number;
}

export interface WritingLintOptions {
  /** Cap reported hits after severity sort (default 12). */
  maxHits?: number;
  /** Skip low-severity single-token vocabulary hits (default true). */
  skipLowSingleTokens?: boolean;
}

const severityRank: Record<AntiSlopSeverity, number> = { high: 0, medium: 1, low: 2 };

function escapeRegExp(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

function normalizeAllowlist(terms: readonly string[]): Set<string> {
  return new Set(terms.map((term) => term.toLowerCase()));
}

const allowlist = normalizeAllowlist(antiSlopCorpus.technicalAllowlist);

function isAllowlisted(match: string): boolean {
  return allowlist.has(match.trim().toLowerCase());
}

function isSingleTokenLiteral(rule: AntiSlopRule): boolean {
  return rule.matchType === "literal" && !/\s/.test(rule.pattern);
}

function compileLiteral(pattern: string): RegExp {
  const escaped = escapeRegExp(pattern);
  // Word boundaries when the pattern starts/ends with a word character.
  const prefix = /^\w/.test(pattern) ? "\\b" : "";
  const suffix = /\w$/.test(pattern) ? "\\b" : "";
  return new RegExp(`${prefix}${escaped}${suffix}`, "giu");
}

function compileRule(rule: AntiSlopRule): RegExp | undefined {
  try {
    if (rule.matchType === "regex") {
      return new RegExp(rule.pattern, "giu");
    }
    return compileLiteral(rule.pattern);
  } catch {
    return undefined;
  }
}

let compiled: { rule: AntiSlopRule; regex: RegExp }[] | undefined;

function compiledRules(): { rule: AntiSlopRule; regex: RegExp }[] {
  if (!compiled) {
    compiled = [];
    for (const rule of antiSlopCorpus.rules) {
      const regex = compileRule(rule);
      if (regex) compiled.push({ rule, regex });
    }
  }
  return compiled;
}

function overlaps(a: WritingHit, b: WritingHit): boolean {
  const aEnd = a.index + a.match.length;
  const bEnd = b.index + b.match.length;
  return a.index < bEnd && b.index < aEnd;
}

/**
 * Scan résumé prose for editorial anti-slop markers.
 * Hits are review signals only — not authorship proof.
 */
export function lintWriting(text: string, options: WritingLintOptions = {}): WritingHit[] {
  const maxHits = options.maxHits ?? 12;
  const skipLowSingleTokens = options.skipLowSingleTokens ?? true;
  if (!text.trim()) return [];

  const hits: WritingHit[] = [];
  for (const { rule, regex } of compiledRules()) {
    if (skipLowSingleTokens && rule.severity === "low" && isSingleTokenLiteral(rule)) {
      // Still keep resume_cliche / assistant_residue / boilerplate single tokens.
      if (!["resume_cliche", "assistant_residue", "boilerplate"].includes(rule.category)) {
        continue;
      }
    }

    regex.lastIndex = 0;
    let match: RegExpExecArray | null;
    while ((match = regex.exec(text)) !== null) {
      const value = match[0] ?? "";
      if (!value || isAllowlisted(value)) {
        if (match.index === regex.lastIndex) regex.lastIndex += 1;
        continue;
      }
      hits.push({
        id: rule.id,
        pattern: rule.pattern,
        category: rule.category,
        severity: rule.severity,
        match: value,
        index: match.index,
      });
      if (match.index === regex.lastIndex) regex.lastIndex += 1;
      // One hit per rule is enough for editorial review.
      break;
    }
  }

  hits.sort(
    (a, b) =>
      severityRank[a.severity] - severityRank[b.severity] ||
      b.match.length - a.match.length ||
      a.index - b.index ||
      a.id.localeCompare(b.id),
  );

  const selected: WritingHit[] = [];
  for (const hit of hits) {
    if (selected.some((other) => overlaps(hit, other))) continue;
    selected.push(hit);
    if (selected.length >= maxHits) break;
  }
  return selected;
}

/** Human-readable warning lines for match/resume UI. */
export function formatWritingWarnings(hits: WritingHit[], label?: string): string[] {
  if (!hits.length) return [];
  const prefix = label ? `${label}: ` : "";
  return hits.map((hit) => {
    const snippet = hit.match.length > 48 ? `${hit.match.slice(0, 45)}…` : hit.match;
    return `${prefix}Review “${snippet}” (${hit.severity} ${hit.category.replace(/_/g, " ")}; ${hit.id}). Editorial signal only — not authorship proof.`;
  });
}

/** Lint several labeled prose fields and merge warnings. */
export function lintWritingFields(
  fields: { label: string; text: string }[],
  options?: WritingLintOptions,
): string[] {
  const warnings: string[] = [];
  for (const field of fields) {
    if (!field.text.trim()) continue;
    warnings.push(...formatWritingWarnings(lintWriting(field.text, options), field.label));
  }
  return warnings;
}
