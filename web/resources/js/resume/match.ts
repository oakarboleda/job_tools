import { isApproved } from "./approval";
import type {
  BulletKeywordRow,
  BulletRow,
  ContentLibrary,
  EmploymentRow,
  JobTitleRow,
  KeywordRow,
  SkillRow,
  SummaryRow,
} from "./library-types";
import {
  BASELINE_SKILLS_BY_PLACEHOLDER,
  EMPLOYER_PLACEHOLDERS,
  skillDedupeKey,
  skillPlaceholderForCategory,
  type SkillPlaceholder,
} from "./library-types";
import { lintWritingFields } from "./writing-lint";

/** Placeholders that always keep a core baseline skill set. */
const BASELINE_SKILL_PLACEHOLDERS: ReadonlySet<SkillPlaceholder> = new Set(
  Object.keys(BASELINE_SKILLS_BY_PLACEHOLDER) as SkillPlaceholder[],
);

function baselineSkillKeys(): Set<string> {
  const keys = new Set<string>();
  for (const skills of Object.values(BASELINE_SKILLS_BY_PLACEHOLDER)) {
    for (const name of skills ?? []) {
      const key = skillDedupeKey(name);
      if (key) keys.add(key);
    }
  }
  return keys;
}

/** Tokens that must not be treated as interchangeable. */
const DISTINCT_TECH = [
  ["java", "javascript"],
  ["javascript", "java"],
  ["react", "react native"],
  ["react native", "react"],
] as const;

const STOPWORDS = new Set([
  "with",
  "that",
  "this",
  "from",
  "have",
  "will",
  "your",
  "their",
  "about",
  "into",
  "over",
  "under",
  "than",
  "then",
  "also",
  "such",
  "using",
  "work",
  "team",
  "role",
  "years",
  "year",
  "experience",
  "ability",
  "strong",
  "must",
  "plus",
  "able",
  "including",
  "across",
  "within",
  "other",
  "and",
  "the",
  "for",
  "our",
  "you",
  "are",
  "job",
  "description",
]);

export interface MatchInput {
  requiredText: string;
  preferredText: string;
  /** Full scraped posting text; used when required/preferred are thin and for extra keyword hits. */
  jobDescription?: string;
  advertisedTitle: string;
}

export interface RankedBullet {
  bullet: BulletRow;
  score: number;
  matchedRequired: string[];
  matchedPreferred: string[];
  matchedDescription: string[];
}

export interface EmployerSelection {
  placeholder: string;
  label: string;
  employerIds: string[];
  employers: EmploymentRow[];
  selectedBullets: BulletRow[];
  candidates: RankedBullet[];
  gap: string | undefined;
}

export type KeywordScoreTier = "high" | "mid" | "low";

export interface KeywordCandidate {
  keywordId: string;
  label: string;
  /** Appears in the scraped job description / qualifications. */
  inJd: boolean;
  /** Supported by an approved bullet or approved skill in the library. */
  hasEvidence: boolean;
  /** 0–100 fit score for UI gradient (evidence + JD placement). */
  score: number;
  tier: KeywordScoreTier;
}

/** Map a keyword fit score onto the high / mid / low gradient band. */
export function keywordScoreTier(score: number): KeywordScoreTier {
  if (score >= 75) return "high";
  if (score >= 45) return "mid";
  return "low";
}

/** Score a JD-linked keyword for selection UI (evidence weighs heaviest). */
export function scoreKeywordCandidate(input: {
  inJd: boolean;
  hasEvidence: boolean;
  inRequired?: boolean;
}): number {
  let score = 0;
  if (input.inJd) score += 35;
  if (input.inRequired) score += 15;
  if (input.hasEvidence) score += 50;
  return Math.min(100, score);
}

export interface MatchResult {
  approvedTitles: JobTitleRow[];
  selectedTitle: JobTitleRow | undefined;
  approvedSummaries: SummaryRow[];
  selectedSummary: SummaryRow | undefined;
  approvedSkills: SkillRow[];
  selectedSkillIds: string[];
  /** Relevance scores used for skill auto-select (approved skills only). */
  skillScores: Record<string, number>;
  employers: EmployerSelection[];
  jdKeywords: string[];
  /** Keyword-bank rows that are approved and appear in the job description. */
  matchedApprovedKeywords: string[];
  /** JD-matched keyword-bank rows the user can include on the resume. */
  keywordCandidates: KeywordCandidate[];
  /** Auto-selected: in the JD and backed by approved historical evidence. */
  selectedKeywordIds: string[];
  keywordsWithoutEvidence: string[];
  unrecognizedTerms: string[];
  warnings: string[];
  blockers: string[];
  canGenerate: boolean;
}

function normalize(text: string): string {
  return text.toLowerCase().replace(/\s+/g, " ").trim();
}

function tokenize(text: string): string[] {
  return normalize(text)
    .split(/[^a-z0-9+#./-]+/)
    .filter((token) => token.length > 1);
}

function significantTokens(text: string): string[] {
  return Array.from(
    new Set(tokenize(text).filter((token) => token.length >= 3 && !STOPWORDS.has(token))),
  );
}

function tokenSet(text: string): Set<string> {
  return new Set(significantTokens(text));
}

/** Jaccard similarity on significant-token sets (0..1). */
export function jaccardSimilarity(a: Iterable<string>, b: Iterable<string>): number {
  const left = new Set(Array.from(a, (token) => normalize(token)).filter(Boolean));
  const right = new Set(Array.from(b, (token) => normalize(token)).filter(Boolean));
  if (!left.size || !right.size) return 0;
  let intersection = 0;
  for (const token of Array.from(left)) {
    if (right.has(token)) intersection += 1;
  }
  return intersection / (left.size + right.size - intersection);
}

/**
 * Section-weighted term index with light IDF over the keyword bank.
 * Required hits outweigh preferred; preferred outweighs body description.
 */
export interface JdTermIndex {
  weights: Map<string, number>;
  required: string;
  preferred: string;
  description: string;
  full: string;
}

export function buildJdTermIndex(
  required: string,
  preferred: string,
  description: string,
  keywords: KeywordRow[],
): JdTermIndex {
  const full = [required, preferred, description].filter((part) => part.trim()).join("\n");
  const df = new Map<string, number>();
  const usableKeywords = keywords.filter((keyword) => keywordUsableForMatching(keyword));
  for (const keyword of usableKeywords) {
    for (const term of expandKeywordTerms(keyword)) {
      const key = normalize(term);
      if (!key) continue;
      df.set(key, (df.get(key) ?? 0) + 1);
    }
  }
  const docs = Math.max(usableKeywords.length, 1);
  const idf = (term: string): number => {
    const key = normalize(term);
    const count = df.get(key) ?? 1;
    return Math.log(1 + docs / count);
  };

  const weights = new Map<string, number>();
  const addSection = (text: string, base: number) => {
    for (const token of significantTokens(text)) {
      const key = normalize(token);
      const next = base * idf(token);
      weights.set(key, Math.max(weights.get(key) ?? 0, next));
    }
    for (const keyword of usableKeywords) {
      for (const term of expandKeywordTerms(keyword)) {
        if (!termMatches(text, term)) continue;
        const key = normalize(term);
        // Phrase/keyword-bank hits get a stronger section weight than raw tokens.
        const next = base * 1.75 * idf(term);
        weights.set(key, Math.max(weights.get(key) ?? 0, next));
      }
    }
  };

  addSection(required, 10);
  addSection(preferred, 4);
  addSection(description, 2.5);
  return { weights, required, preferred, description, full };
}

/** Weighted overlap of candidate text against the JD term index (TF × section/IDF weight). */
export function scoreTextAgainstIndex(text: string, index: JdTermIndex): {
  score: number;
  matchedTerms: string[];
} {
  if (!text.trim() || index.weights.size === 0) return { score: 0, matchedTerms: [] };
  const matchedTerms: string[] = [];
  let score = 0;
  const seen = new Set<string>();

  for (const [term, weight] of Array.from(index.weights.entries())) {
    if (!termMatches(text, term)) continue;
    const key = normalize(term);
    if (seen.has(key)) continue;
    seen.add(key);
    matchedTerms.push(term);
    // Longer phrases are more specific → slight length bonus.
    const specificity = 1 + Math.min(term.split(/\s+/).length - 1, 3) * 0.15;
    score += weight * specificity;
  }

  // Soft cosine-like boost from token overlap vs required section.
  const overlap = jaccardSimilarity(tokenSet(text), tokenSet(index.required || index.full));
  score += overlap * 6;
  return { score: Math.round(score * 100) / 100, matchedTerms };
}

/** Auto-select skills with relative threshold + per-category coverage. */
export function selectSkillsByRelevance(
  scored: ReadonlyArray<{ skill: SkillRow; score: number }>,
): string[] {
  const positive = [...scored]
    .filter((row) => row.score > 0)
    .sort((a, b) => b.score - a.score || a.skill.skillId.localeCompare(b.skill.skillId));
  if (!positive.length) return [];

  const maxScore = positive[0]!.score;
  const threshold = Math.max(3, maxScore * 0.35);
  const selected = new Map<string, { skill: SkillRow; score: number }>();

  for (const row of positive) {
    if (row.score >= threshold) selected.set(row.skill.skillId, row);
  }

  // Keep at least the strongest skill in each category that still has meaningful signal.
  const categoryFloor = Math.max(1.5, maxScore * 0.22);
  const bestByCategory = new Map<string, { skill: SkillRow; score: number }>();
  for (const row of positive) {
    const category = normalize(row.skill.category) || "uncategorized";
    const prev = bestByCategory.get(category);
    if (!prev || row.score > prev.score) bestByCategory.set(category, row);
  }
  for (const row of Array.from(bestByCategory.values())) {
    if (row.score >= categoryFloor) selected.set(row.skill.skillId, row);
  }

  return Array.from(selected.values())
    .sort((a, b) => b.score - a.score || a.skill.skillId.localeCompare(b.skill.skillId))
    .map((row) => row.skill.skillId);
}

/**
 * Always include approved sheet skills that match the Languages/Frontend baseline
 * list (by deduped name), so those placeholders stay filled without duplicates.
 */
export function ensureBaselineSkillIds(
  selectedIds: readonly string[],
  approvedSkills: readonly SkillRow[],
): string[] {
  const baselineKeys = baselineSkillKeys();
  const ordered = [...selectedIds];
  const seen = new Set(selectedIds);
  for (const skill of approvedSkills) {
    if (seen.has(skill.skillId)) continue;
    const placeholder = skillPlaceholderForCategory(skill.category);
    if (!BASELINE_SKILL_PLACEHOLDERS.has(placeholder)) continue;
    if (!baselineKeys.has(skillDedupeKey(skill.skill))) continue;
    seen.add(skill.skillId);
    ordered.push(skill.skillId);
  }
  return ordered;
}

function expandKeywordTerms(keyword: KeywordRow): string[] {
  const terms = [keyword.primaryKeyword, ...keyword.alternateTerminology.split(/[,;/|]/)];
  return terms.map(normalize).filter(Boolean);
}

/** Keyword bank is vocabulary for matching; only exclude explicitly rejected rows. */
function keywordUsableForMatching(keyword: KeywordRow): boolean {
  const status = normalize(keyword.status);
  if (!status) return true;
  if (["not approved", "rejected", "do not use", "blocked", "denied", "false"].includes(status)) {
    return false;
  }
  return true;
}

/**
 * True when needle appears in haystack as a whole term/phrase,
 * without treating distinct technologies as equivalent.
 */
export function termMatches(haystack: string, needle: string): boolean {
  const h = normalize(haystack);
  const n = normalize(needle);
  if (!n || !h) return false;

  if (n === "java") {
    return /(?:^|[^a-z0-9])java(?:[^a-z0-9]|$)/.test(h);
  }
  if (n === "javascript" || n === "js") {
    return /\bjavascript\b/.test(h) || /(?:^|[^a-z0-9])js(?:[^a-z0-9]|$)/.test(h);
  }
  if (n === "react native") {
    return h.includes("react native");
  }
  if (n === "react") {
    const withoutNative = h.split("react native").join(" ");
    return /(?:^|[^a-z0-9])react(?:[^a-z0-9]|$)/.test(withoutNative);
  }

  if (n.includes(" ")) {
    return h.includes(n);
  }
  const pattern = new RegExp(`(?:^|[^a-z0-9])${escapeRegExp(n)}(?:[^a-z0-9]|$)`);
  return pattern.test(h);
}

function escapeRegExp(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

/** Java must not match JavaScript and vice versa. */
export function keywordsConflict(a: string, b: string): boolean {
  const left = normalize(a);
  const right = normalize(b);
  for (const [from, to] of DISTINCT_TECH) {
    if ((left === from && right === to) || (left === to && right === from)) return true;
  }
  return false;
}

function bulletKeywordText(
  bullet: BulletRow,
  mappings: BulletKeywordRow[],
  keywords: KeywordRow[],
): string {
  const mapped = mappings
    .filter((row) => row.bulletId === bullet.bulletId && isApproved(row.mappingStatus))
    .flatMap((row) => {
      const keyword = keywords.find((item) => item.id === row.keywordId);
      return [row.keyword, keyword?.primaryKeyword, keyword?.alternateTerminology].filter(Boolean);
    });
  return [bullet.existingBullet, bullet.metricsOutcomes, ...mapped].join(" ");
}

function corpusForMatch(input: MatchInput): {
  required: string;
  preferred: string;
  description: string;
  full: string;
} {
  const description = input.jobDescription?.trim() ?? "";
  const required = input.requiredText.trim() || description;
  const preferred = input.preferredText.trim();
  const full = [input.requiredText, input.preferredText, description].filter((part) => part.trim()).join("\n");
  return { required, preferred, description, full };
}

/** Keywords from the bank that appear in the job description corpus. */
export function extractJdKeywords(fullJd: string, keywords: KeywordRow[]): string[] {
  const found: string[] = [];
  for (const keyword of keywords) {
    if (!keywordUsableForMatching(keyword)) continue;
    for (const term of expandKeywordTerms(keyword)) {
      if (!termMatches(fullJd, term)) continue;
      const label = keyword.primaryKeyword || term;
      if (!found.some((item) => normalize(item) === normalize(label))) found.push(label);
      break;
    }
  }
  return found;
}

/** Approved keyword-bank rows whose terms appear in the job description. */
export function extractMatchedApprovedKeywords(
  fullJd: string,
  keywords: KeywordRow[],
): string[] {
  const found: string[] = [];
  for (const keyword of keywords) {
    if (!isApproved(keyword.status)) continue;
    for (const term of expandKeywordTerms(keyword)) {
      if (!termMatches(fullJd, term)) continue;
      const label = keyword.primaryKeyword || term;
      if (!found.some((item) => normalize(item) === normalize(label))) found.push(label);
      break;
    }
  }
  return found;
}

function classifyMatchedTerms(
  terms: string[],
  requiredText: string,
  preferredText: string,
): Pick<RankedBullet, "matchedRequired" | "matchedPreferred" | "matchedDescription"> {
  const matchedRequired: string[] = [];
  const matchedPreferred: string[] = [];
  const matchedDescription: string[] = [];
  for (const term of terms) {
    if (termMatches(requiredText, term)) matchedRequired.push(term);
    else if (termMatches(preferredText, term)) matchedPreferred.push(term);
    else matchedDescription.push(term);
  }
  return { matchedRequired, matchedPreferred, matchedDescription };
}

export function scoreBullet(
  bullet: BulletRow,
  requiredText: string,
  preferredText: string,
  descriptionText: string,
  mappings: BulletKeywordRow[],
  keywords: KeywordRow[],
  index?: JdTermIndex,
): RankedBullet {
  const text = bulletKeywordText(bullet, mappings, keywords);
  const termIndex =
    index ?? buildJdTermIndex(requiredText, preferredText, descriptionText, keywords);
  const { score: overlapScore, matchedTerms } = scoreTextAgainstIndex(text, termIndex);
  const { matchedRequired, matchedPreferred, matchedDescription } = classifyMatchedTerms(
    matchedTerms,
    requiredText,
    preferredText,
  );

  let score = overlapScore;
  // Contribution / seniority / outcomes — SKILL ranking dimensions beyond keyword counts.
  if (/\b(led|owned|architected|mentored|spearheaded)\b/i.test(bullet.existingBullet)) score += 4;
  if (/\b(built|implemented|designed|shipped|launched|delivered)\b/i.test(bullet.existingBullet)) {
    score += 2.5;
  }
  if (bullet.metricsOutcomes.trim()) score += 3;
  // Required-coverage density: reward bullets that hit a larger share of required signals.
  const requiredTerms = Array.from(termIndex.weights.keys()).filter((term) =>
    termMatches(requiredText, term),
  );
  if (requiredTerms.length) {
    const covered = requiredTerms.filter((term) => termMatches(text, term)).length;
    score += (covered / requiredTerms.length) * 8;
  }

  return {
    bullet,
    score: Math.round(score * 100) / 100,
    matchedRequired,
    matchedPreferred,
    matchedDescription,
  };
}

function matchedTermSet(candidate: RankedBullet): Set<string> {
  return new Set(
    [...candidate.matchedRequired, ...candidate.matchedPreferred, ...candidate.matchedDescription].map(
      normalize,
    ),
  );
}

/**
 * Maximal Marginal Relevance: pick high-score bullets while penalizing overlap with
 * already chosen accomplishments (variety without abandoning relevance).
 */
export function selectDistinctBullets(
  ranked: RankedBullet[],
  count: number,
  lambda = 0.4,
): BulletRow[] {
  const pool = [...ranked].sort(
    (a, b) => b.score - a.score || a.bullet.bulletId.localeCompare(b.bullet.bulletId),
  );
  const selected: RankedBullet[] = [];
  const seenIds = new Set<string>();
  const seenWording = new Set<string>();

  while (selected.length < count && pool.length) {
    let bestIndex = -1;
    let bestMmr = Number.NEGATIVE_INFINITY;
    for (let index = 0; index < pool.length; index += 1) {
      const candidate = pool[index]!;
      const id = candidate.bullet.bulletId;
      const wording = normalize(candidate.bullet.existingBullet);
      if (!id || seenIds.has(id) || seenWording.has(wording)) continue;
      const redundancy = selected.length
        ? Math.max(...selected.map((row) => jaccardSimilarity(matchedTermSet(candidate), matchedTermSet(row))))
        : 0;
      const mmr = (1 - lambda) * candidate.score - lambda * redundancy * Math.max(candidate.score, 1);
      if (mmr > bestMmr) {
        bestMmr = mmr;
        bestIndex = index;
      }
    }
    if (bestIndex < 0) break;
    const chosen = pool.splice(bestIndex, 1)[0]!;
    seenIds.add(chosen.bullet.bulletId);
    seenWording.add(normalize(chosen.bullet.existingBullet));
    selected.push(chosen);
  }

  return selected.map((row) => row.bullet);
}

/**
 * Match an employer ID to a slot alias.
 * Exact codes only by default (ST/IT must not substring-match company names).
 * `SCC{number}` style aliases match that prefix plus one or more digits (e.g. SCC1).
 */
export function employerIdMatchesAlias(employerId: string, alias: string): boolean {
  const id = normalize(employerId);
  const pattern = normalize(alias);
  if (!id || !pattern) return false;
  if (pattern.endsWith("{number}")) {
    const prefix = pattern.slice(0, -"{number}".length);
    if (!prefix) return false;
    return new RegExp(`^${escapeRegExp(prefix)}\\d+$`).test(id);
  }
  return id === pattern;
}

/** Match template slots to employment rows by employer ID aliases. */
export function findEmployersForAliases(
  employment: EmploymentRow[],
  aliases: readonly string[],
): EmploymentRow[] {
  return employment.filter((row) =>
    aliases.some((alias) => employerIdMatchesAlias(row.employerId, alias)),
  );
}

function scoreTextAgainstJd(
  text: string,
  required: string,
  preferred: string,
  full: string,
  keywords: KeywordRow[],
  index?: JdTermIndex,
): number {
  const termIndex = index ?? buildJdTermIndex(required, preferred, full, keywords);
  return scoreTextAgainstIndex(text, termIndex).score;
}

/** Rank approved profile job titles for a résumé headline against a posting. */
export function rankJobTitles(
  library: ContentLibrary,
  advertisedTitle: string,
  required: string,
  preferred: string,
  description: string,
  index?: JdTermIndex,
): Array<{ title: JobTitleRow; score: number }> {
  const termIndex = index ?? buildJdTermIndex(required, preferred, description, library.keywords);
  const full = [required, preferred, description].filter((part) => part.trim()).join("\n");

  return library.jobTitles
    .filter((row) => isApproved(row.approved))
    .map((title) => ({
      title,
      score:
        (normalize(title.jobTitle) === normalize(advertisedTitle) ? 100 : 0) +
        scoreTextAgainstJd(title.jobTitle, required, preferred, full, library.keywords, termIndex),
    }))
    .sort((a, b) => b.score - a.score || a.title.id.localeCompare(b.title.id));
}

/** Score an approved skill against the JD index; direct name hits get an extra boost. */
export function scoreSkill(
  skill: SkillRow,
  index: JdTermIndex,
  keywords: KeywordRow[],
): number {
  const skillName = skill.skill.trim();
  if (!skillName) return 0;
  let { score } = scoreTextAgainstIndex(skillName, index);

  // Direct presence on the scraped page is strong evidence.
  if (termMatches(index.full || index.required, skillName)) {
    score += 12;
  } else {
    for (const keyword of keywords) {
      if (!keywordUsableForMatching(keyword)) continue;
      const terms = expandKeywordTerms(keyword);
      const linked = terms.some(
        (term) => termMatches(skillName, term) || termMatches(term, skillName),
      );
      if (!linked) continue;
      if (terms.some((term) => termMatches(index.full || index.required, term))) {
        score += 9;
        break;
      }
    }
  }

  // Mild recency signal when lastUsed looks like a recent year.
  const year = Number.parseInt(skill.lastUsed, 10);
  if (Number.isFinite(year) && year >= 2020) {
    score += Math.min(year - 2019, 6) * 0.35;
  }

  return Math.round(score * 100) / 100;
}

/**
 * True when an approved skill should be considered for pre-check: its name (or a linked
 * keyword-bank term) appears in the scraped job description / qualifications corpus.
 */
export function skillAppearsInJd(
  skill: SkillRow,
  jdCorpus: string,
  keywords: KeywordRow[],
): boolean {
  const skillName = skill.skill.trim();
  if (!skillName || !jdCorpus.trim()) return false;
  if (termMatches(jdCorpus, skillName)) return true;

  for (const keyword of keywords) {
    if (!keywordUsableForMatching(keyword)) continue;
    const terms = expandKeywordTerms(keyword);
    const linkedToSkill = terms.some(
      (term) => termMatches(skillName, term) || termMatches(term, skillName),
    );
    if (!linkedToSkill) continue;
    if (terms.some((term) => termMatches(jdCorpus, term))) return true;
  }
  return false;
}

function keywordHasApprovedEvidence(keyword: KeywordRow, library: ContentLibrary): boolean {
  const terms = expandKeywordTerms(keyword);
  if (!terms.length) return false;
  const hasApprovedBullet = library.bullets.some((bullet) => {
    if (!isApproved(bullet.status)) return false;
    const text = bulletKeywordText(bullet, library.bulletKeywords, library.keywords);
    return terms.some((term) => termMatches(text, term));
  });
  if (hasApprovedBullet) return true;
  return library.skills.some(
    (skill) =>
      isApproved(skill.verified) && terms.some((term) => termMatches(skill.skill, term)),
  );
}

/** JD-matched keyword-bank rows, marked when approved historical evidence exists. */
export function rankKeywordCandidates(
  jdCorpus: string,
  library: ContentLibrary,
  requiredText = "",
): KeywordCandidate[] {
  const candidates: KeywordCandidate[] = [];
  const seen = new Set<string>();
  for (const keyword of library.keywords) {
    if (!keywordUsableForMatching(keyword)) continue;
    const terms = expandKeywordTerms(keyword);
    const inJd = terms.some((term) => termMatches(jdCorpus, term));
    if (!inJd) continue;
    const label = keyword.primaryKeyword || terms[0] || keyword.id;
    const key = normalize(label);
    if (!key || seen.has(key)) continue;
    seen.add(key);
    const hasEvidence = keywordHasApprovedEvidence(keyword, library);
    const inRequired = terms.some((term) => termMatches(requiredText, term));
    const score = scoreKeywordCandidate({ inJd: true, hasEvidence, inRequired });
    candidates.push({
      keywordId: keyword.id,
      label,
      inJd: true,
      hasEvidence,
      score,
      tier: keywordScoreTier(score),
    });
  }
  return candidates.sort(
    (a, b) => b.score - a.score || a.label.localeCompare(b.label),
  );
}

export function findKeywordsWithoutEvidence(
  requiredText: string,
  preferredText: string,
  descriptionText: string,
  library: ContentLibrary,
): { withoutEvidence: string[]; unrecognized: string[] } {
  const jd = `${requiredText}\n${preferredText}\n${descriptionText}`;
  const withoutEvidence: string[] = [];
  const bankTerms = new Set<string>();

  for (const keyword of library.keywords) {
    if (!keywordUsableForMatching(keyword)) continue;
    for (const term of expandKeywordTerms(keyword)) {
      bankTerms.add(term);
      if (!termMatches(jd, term)) continue;
      if (!keywordHasApprovedEvidence(keyword, library)) {
        withoutEvidence.push(keyword.primaryKeyword || term);
      }
    }
  }

  const unrecognized: string[] = [];
  for (const token of significantTokens(jd)) {
    if (token.length < 4) continue;
    let found = false;
    for (const term of Array.from(bankTerms)) {
      if (termMatches(term, token) || termMatches(token, term)) {
        found = true;
        break;
      }
    }
    if (!found && !unrecognized.includes(token)) unrecognized.push(token);
  }

  return { withoutEvidence: Array.from(new Set(withoutEvidence)), unrecognized };
}

export function buildMatch(library: ContentLibrary, input: MatchInput): MatchResult {
  const warnings: string[] = [];
  const blockers: string[] = [];
  const { required, preferred, description, full } = corpusForMatch(input);
  const jdIndex = buildJdTermIndex(required, preferred, description || full, library.keywords);
  const jdCorpus = full || required;
  const jdKeywords = extractJdKeywords(jdCorpus, library.keywords);
  const matchedApprovedKeywords = extractMatchedApprovedKeywords(jdCorpus, library.keywords);
  const keywordCandidates = rankKeywordCandidates(jdCorpus, library, required);
  const selectedKeywordIds = keywordCandidates
    .filter((row) => row.hasEvidence)
    .map((row) => row.keywordId);

  if (!full.trim()) {
    warnings.push("No job description or qualifications text provided. Matching cannot rank bullets by keywords.");
  } else if (jdKeywords.length) {
    warnings.push(`Job-description keywords considered: ${jdKeywords.slice(0, 15).join(", ")}${jdKeywords.length > 15 ? "…" : ""}.`);
  }
  if (selectedKeywordIds.length) {
    const labels = keywordCandidates
      .filter((row) => selectedKeywordIds.includes(row.keywordId))
      .map((row) => row.label);
    warnings.push(
      `Auto-selected ${labels.length} keyword${labels.length === 1 ? "" : "s"} that match the posting and have approved historical evidence: ${labels.slice(0, 12).join(", ")}${labels.length > 12 ? "…" : ""}. Remove any that do not fit, or add missing ones from the table.`,
    );
  } else if (keywordCandidates.length) {
    warnings.push(
      "Keywords matched the posting but lack approved bullet/skill evidence. Add any you can support from the table below.",
    );
  }

  const approvedTitles = library.jobTitles.filter((row) => isApproved(row.approved));
  const scoredTitles = approvedTitles
    .map((title) => ({
      title,
      score:
        (normalize(title.jobTitle) === normalize(input.advertisedTitle) ? 100 : 0) +
        scoreTextAgainstJd(title.jobTitle, required, preferred, full, library.keywords, jdIndex),
    }))
    .sort((a, b) => b.score - a.score || a.title.id.localeCompare(b.title.id));
  const selectedTitle = scoredTitles[0]?.title;
  if (selectedTitle && normalize(selectedTitle.jobTitle) !== normalize(input.advertisedTitle) && input.advertisedTitle.trim()) {
    warnings.push(
      `Suggested headline “${selectedTitle.jobTitle}” from keyword fit (advertised title was “${input.advertisedTitle}”).`,
    );
  }
  if (approvedTitles.length === 0) {
    blockers.push(
      `No approved job titles are available (${library.jobTitles.length} in library). Set Approved to Yes or Approved, then reload.`,
    );
  }

  const approvedSummaries = library.summaries.filter((row) => isApproved(row.status));
  const scoredSummaries = approvedSummaries
    .map((summary) => ({
      summary,
      score: scoreTextAgainstJd(
        `${summary.focus} ${summary.summary}`,
        required,
        preferred,
        full,
        library.keywords,
        jdIndex,
      ),
    }))
    .sort((a, b) => b.score - a.score || a.summary.summaryId.localeCompare(b.summary.summaryId));
  const selectedSummary = scoredSummaries[0]?.summary;
  if (!selectedSummary) {
    warnings.push("No approved professional summary is available. Leave the summary unresolved until wording is approved.");
  } else if ((scoredSummaries[0]?.score ?? 0) === 0) {
    warnings.push("No summary strongly matched the job keywords; using the first approved summary.");
  }

  const approvedSkills = library.skills.filter((row) => isApproved(row.verified));
  const scoredSkills = approvedSkills
    .map((skill) => ({
      skill,
      score: scoreSkill(skill, jdIndex, library.keywords),
      matched: skillAppearsInJd(skill, jdCorpus, library.keywords),
    }))
    .sort((a, b) => b.score - a.score || a.skill.skillId.localeCompare(b.skill.skillId));
  // Ranked selection + always-on Languages/Frontend baseline; user can still uncheck.
  const rankedSkillIds = selectSkillsByRelevance(scoredSkills);
  const selectedSkillIds = ensureBaselineSkillIds(rankedSkillIds, approvedSkills);
  const skillScores: Record<string, number> = {};
  for (const row of scoredSkills) skillScores[row.skill.skillId] = row.score;
  const baselineAdded = selectedSkillIds.length - rankedSkillIds.length;
  if (approvedSkills.length && !selectedSkillIds.length && jdCorpus.trim()) {
    warnings.push("No approved skills scored high enough against the scraped page; select skills manually.");
  } else if (selectedSkillIds.length) {
    const top = scoredSkills
      .filter((row) => rankedSkillIds.includes(row.skill.skillId))
      .slice(0, 5)
      .map((row) => `${row.skill.skill} (${row.score.toFixed(1)})`)
      .join(", ");
    const baselineNote =
      baselineAdded > 0
        ? ` Also kept ${baselineAdded} approved Languages/Frontend skill${baselineAdded === 1 ? "" : "s"} as a baseline.`
        : "";
    warnings.push(
      `Ranked and pre-selected ${rankedSkillIds.length} approved skill${rankedSkillIds.length === 1 ? "" : "s"} from scraped-page relevance${top ? `: ${top}` : ""}.${baselineNote} Remove any that do not fit, or add missing ones from the table.`,
    );
  }

  const { withoutEvidence, unrecognized } = findKeywordsWithoutEvidence(
    required,
    preferred,
    description,
    library,
  );
  if (withoutEvidence.length) {
    warnings.push(`Keywords recognized without approved evidence: ${withoutEvidence.join(", ")}.`);
  }
  if (unrecognized.length) {
    warnings.push(
      `Qualifications absent from the keyword bank need human review: ${unrecognized.slice(0, 20).join(", ")}${unrecognized.length > 20 ? "…" : ""}.`,
    );
  }

  for (const row of library.employment) {
    if (!row.start.trim() || !row.end.trim()) {
      warnings.push(`Employment “${row.company}” (${row.employerId}) has unresolved dates.`);
    }
  }

  const approvedBulletTotal = library.bullets.filter((bullet) => isApproved(bullet.status)).length;
  if (library.bullets.length > 0 && approvedBulletTotal === 0) {
    warnings.push(
      `0 of ${library.bullets.length} bullets are approved. Source-supported / Review rows stay blocked until Status is Yes or Approved.`,
    );
  }

  const employers: EmployerSelection[] = EMPLOYER_PLACEHOLDERS.map((slot) => {
    const employersForSlot = findEmployersForAliases(library.employment, slot.employerAliases);
    const employerIds = employersForSlot.map((row) => row.employerId);
    const idSet = new Set(employerIds.map(normalize));
    const slotBulletTotal = library.bullets.filter((bullet) => idSet.has(normalize(bullet.employerId))).length;
    // Rank every slot bullet for the dropdown; only auto-select approved ones.
    const ranked = library.bullets
      .filter((bullet) => idSet.has(normalize(bullet.employerId)))
      .map((bullet) =>
        scoreBullet(
          bullet,
          required,
          preferred,
          description || full,
          library.bulletKeywords,
          library.keywords,
          jdIndex,
        ),
      )
      .sort((a, b) => {
        const aOk = isApproved(a.bullet.status) ? 1 : 0;
        const bOk = isApproved(b.bullet.status) ? 1 : 0;
        return bOk - aOk || b.score - a.score || a.bullet.bulletId.localeCompare(b.bullet.bulletId);
      });
    const selectedBullets = selectDistinctBullets(
      ranked.filter((row) => isApproved(row.bullet.status)),
      3,
    );
    let gap: string | undefined;
    if (employersForSlot.length === 0) {
      gap = `No employment rows matched aliases for ${slot.label}.`;
      warnings.push(gap);
      blockers.push(`${slot.label} needs 3 distinct approved bullets; found 0.`);
    } else if (selectedBullets.length < 3) {
      gap = `${slot.label} needs 3 distinct approved bullets; found ${selectedBullets.length} approved of ${slotBulletTotal} total. Set Status to Yes or Approved.`;
      blockers.push(gap);
    } else if (ranked[0] && ranked[0].score === 0) {
      warnings.push(
        `${slot.label}: no keyword overlap with the job description; bullets were chosen without JD signal.`,
      );
    }
    return {
      placeholder: slot.placeholder,
      label: slot.label,
      employerIds,
      employers: employersForSlot,
      selectedBullets,
      candidates: ranked,
      gap,
    };
  });

  const canGenerate = blockers.length === 0 && Boolean(selectedTitle);

  const proseFields: { label: string; text: string }[] = [];
  if (selectedSummary?.summary) {
    proseFields.push({ label: "Summary", text: selectedSummary.summary });
  }
  for (const employer of employers) {
    employer.selectedBullets.forEach((bullet, index) => {
      proseFields.push({
        label: `${employer.label} bullet ${index + 1}`,
        text: bullet.existingBullet,
      });
    });
  }
  warnings.push(...lintWritingFields(proseFields));

  return {
    approvedTitles,
    selectedTitle,
    approvedSummaries,
    selectedSummary,
    approvedSkills,
    selectedSkillIds,
    skillScores,
    employers,
    jdKeywords,
    matchedApprovedKeywords,
    keywordCandidates,
    selectedKeywordIds,
    keywordsWithoutEvidence: withoutEvidence,
    unrecognizedTerms: unrecognized,
    warnings,
    blockers,
    canGenerate,
  };
}

/** Re-validate a user-adjusted selection before save. */
export function validateSelection(
  library: ContentLibrary,
  selection: {
    titleId: string | undefined;
    summaryId: string | undefined;
    skillIds: string[];
    bulletsByPlaceholder: Record<string, string[]>;
  },
): { blockers: string[]; warnings: string[] } {
  const blockers: string[] = [];
  const warnings: string[] = [];

  const title = library.jobTitles.find((row) => row.id === selection.titleId);
  if (!title || !isApproved(title.approved)) {
    blockers.push("Select an approved job title headline.");
  }

  if (selection.summaryId) {
    const summary = library.summaries.find((row) => row.summaryId === selection.summaryId);
    if (!summary || !isApproved(summary.status)) {
      blockers.push("Selected summary is not approved.");
    }
  } else {
    warnings.push("No professional summary selected.");
  }

  for (const skillId of selection.skillIds) {
    const skill = library.skills.find((row) => row.skillId === skillId);
    if (!skill || !isApproved(skill.verified)) {
      blockers.push(`Skill ${skillId} is not approved.`);
    }
  }

  const proseFields: { label: string; text: string }[] = [];
  if (selection.summaryId) {
    const summary = library.summaries.find((row) => row.summaryId === selection.summaryId);
    if (summary?.summary) proseFields.push({ label: "Summary", text: summary.summary });
  }

  for (const slot of EMPLOYER_PLACEHOLDERS) {
    const ids = selection.bulletsByPlaceholder[slot.placeholder] ?? [];
    if (ids.length !== 3) {
      blockers.push(`${slot.label} must have exactly 3 bullets.`);
      continue;
    }
    if (new Set(ids).size !== 3) {
      const dupes = ids.filter((id, index) => ids.indexOf(id) !== index);
      blockers.push(
        `${slot.label} has duplicate bullet IDs (${Array.from(new Set(dupes)).join(", ")}). Pick three different bullets.`,
      );
      continue;
    }
    const allowedEmployers = findEmployersForAliases(library.employment, slot.employerAliases);
    const allowedIds = new Set(allowedEmployers.map((row) => normalize(row.employerId)));
    const wordings = new Set<string>();
    ids.forEach((id, index) => {
      const bullet = library.bullets.find((row) => row.bulletId === id);
      if (!bullet || !isApproved(bullet.status)) {
        blockers.push(`Bullet ${id} is not approved.`);
        return;
      }
      if (allowedIds.size > 0 && !allowedIds.has(normalize(bullet.employerId))) {
        blockers.push(`Bullet ${id} does not belong to ${slot.label}.`);
        return;
      }
      const wording = normalize(bullet.existingBullet);
      if (wordings.has(wording)) blockers.push(`${slot.label} repeats the same accomplishment wording.`);
      wordings.add(wording);
      proseFields.push({
        label: `${slot.label} bullet ${index + 1}`,
        text: bullet.existingBullet,
      });
    });
  }

  warnings.push(...lintWritingFields(proseFields));

  return { blockers, warnings };
}
