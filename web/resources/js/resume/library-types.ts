export interface ResumeLibrarySettings {
  spreadsheetId: string;
  spreadsheetName: string;
  templateDocId: string;
  templateDocName: string;
  defaultOutputFolderId: string;
  defaultOutputFolderName: string;
  /** Optional source folder for “save beside source”; never chosen silently. */
  sourceFolderId: string;
  sourceFolderName: string;
}

export type DestinationMode = "default" | "beside-source" | "custom";

export interface JobTitleRow {
  id: string;
  jobTitle: string;
  approved: string;
  evidence: string;
  reviewNotes: string;
}

export interface KeywordRow {
  id: string;
  primaryKeyword: string;
  alternateTerminology: string;
  category: string;
  status: string;
  source: string;
}

export interface SkillRow {
  skillId: string;
  skill: string;
  category: string;
  lastUsed: string;
  verified: string;
  source: string;
  reviewNotes: string;
}

export interface EmploymentRow {
  employerId: string;
  company: string;
  originalTitle: string;
  start: string;
  end: string;
  location: string;
  employmentType: string;
  source: string;
  status: string;
  documentation: string;
  reviewNotes: string;
}

export interface BulletRow {
  bulletId: string;
  employerId: string;
  existingBullet: string;
  status: string;
  metricsOutcomes: string;
  source: string;
  sourceLocation: string;
  documentation: string;
  reviewNotes: string;
}

export interface BulletKeywordRow {
  bulletId: string;
  keywordId: string;
  keyword: string;
  mappingStatus: string;
  source: string;
}

export interface SummaryRow {
  summaryId: string;
  focus: string;
  summary: string;
  status: string;
  source: string;
  reviewNotes: string;
}

export interface ResumeHistoryRow {
  resumeId: string;
  company: string;
  targetTitle: string;
  date: string;
  document: string;
  selectedSkillIds: string;
  selectedBulletIds: string;
  summaryId: string;
  jobPostingUrl: string;
  status: string;
  notes: string;
}

export interface ContentLibrary {
  jobTitles: JobTitleRow[];
  keywords: KeywordRow[];
  skills: SkillRow[];
  employment: EmploymentRow[];
  bullets: BulletRow[];
  bulletKeywords: BulletKeywordRow[];
  summaries: SummaryRow[];
  resumeHistory: ResumeHistoryRow[];
}

/** Template employer slots and their EXP placeholders. */
export const EMPLOYER_PLACEHOLDERS: ReadonlyArray<{
  placeholder: string;
  employerAliases: readonly string[];
  label: string;
}> = [
  { placeholder: "{{EXP_SAN}}", employerAliases: ["SAN"], label: "Straight Arrow / SAN" },
  { placeholder: "{{EXP_SC}}", employerAliases: ["SC23"], label: "Shared Creatives (SC23)" },
  { placeholder: "{{EXP_UHG}}", employerAliases: ["UHG"], label: "UnitedHealth Group / Optum" },
  { placeholder: "{{EXP_SC3}}", employerAliases: ["SC20"], label: "Shared Creatives (SC20)" },
  { placeholder: "{{EXP_ST}}", employerAliases: ["ST"], label: "Star Tribune" },
  { placeholder: "{{EXP_IT}}", employerAliases: ["IT"], label: "Irish Titan" },
  {
    placeholder: "{{EXP_INDEPENDENT_PROJECTS}}",
    employerAliases: ["SCC", "SCC{number}"],
    label: "Independent projects / SCC",
  },
];

export const AMBIGUOUS_PLACEHOLDERS = ["{{EXP_SCT}}"] as const;

export const SKILL_PLACEHOLDERS = [
  "{{SKILLS_LANGUAGES}}",
  "{{SKILLS_FRONTEND}}",
  "{{SKILLS_BACKEND}}",
  "{{SKILLS_DATA}}",
  "{{SKILLS_QUALITY}}",
] as const;

export type SkillPlaceholder = (typeof SKILL_PLACEHOLDERS)[number];

/** Combined / alternate placeholders accepted in the Docs template. */
export const SKILLS_COMBINED_PLACEHOLDERS = ["{{SKILLS}}", "{{TECHNICAL_SKILLS}}"] as const;
export const KEYWORD_PLACEHOLDERS = ["{{KEYWORDS}}", "{{MATCHED_KEYWORDS}}"] as const;

/**
 * Always-on core skills for Languages / Frontend placeholders.
 * Matched sheet skills are merged on top without duplicating these labels.
 */
export const BASELINE_SKILLS_BY_PLACEHOLDER: Readonly<Partial<Record<SkillPlaceholder, readonly string[]>>> = {
  "{{SKILLS_LANGUAGES}}": [
    "TypeScript",
    "JavaScript (ES6+)",
    "Python",
    "PHP",
    "SQL",
    "Java",
    "C++",
    "HTML5",
    "CSS3",
  ],
  "{{SKILLS_FRONTEND}}": [
    "React",
    "React Native",
    "Next.js",
    "Tailwind CSS",
    "Design Tokens",
    "Component Libraries (Abyss Library, Atomic Design)",
    "WordPress Block Themes",
    "WCAG 2.0",
  ],
};

/** Normalize a skill label for duplicate detection (ignore parentheticals / punctuation). */
export function skillDedupeKey(name: string): string {
  return name
    .toLowerCase()
    .replace(/\([^)]*\)/g, " ")
    .replace(/[^a-z0-9+#.]+/g, " ")
    .trim()
    .replace(/\s+/g, " ");
}

/** Baseline first, then extras — skip labels that already appear under the same dedupe key. */
export function mergeSkillsWithoutDuplicates(
  baseline: readonly string[],
  extras: readonly string[],
): string[] {
  const result: string[] = [];
  const seen = new Set<string>();
  for (const name of [...baseline, ...extras]) {
    const trimmed = name.trim();
    if (!trimmed) continue;
    const key = skillDedupeKey(trimmed);
    if (!key || seen.has(key)) continue;
    seen.add(key);
    result.push(trimmed);
  }
  return result;
}

export const SKILL_CATEGORY_TO_PLACEHOLDER: Record<string, SkillPlaceholder> = {
  languages: "{{SKILLS_LANGUAGES}}",
  language: "{{SKILLS_LANGUAGES}}",
  "core languages": "{{SKILLS_LANGUAGES}}",
  frontend: "{{SKILLS_FRONTEND}}",
  "front-end": "{{SKILLS_FRONTEND}}",
  "front end": "{{SKILLS_FRONTEND}}",
  "frontend & design systems": "{{SKILLS_FRONTEND}}",
  "frontend and design systems": "{{SKILLS_FRONTEND}}",
  backend: "{{SKILLS_BACKEND}}",
  "back-end": "{{SKILLS_BACKEND}}",
  "back end": "{{SKILLS_BACKEND}}",
  data: "{{SKILLS_DATA}}",
  database: "{{SKILLS_DATA}}",
  databases: "{{SKILLS_DATA}}",
  quality: "{{SKILLS_QUALITY}}",
  qa: "{{SKILLS_QUALITY}}",
  testing: "{{SKILLS_QUALITY}}",
  test: "{{SKILLS_QUALITY}}",
};

/** Map a sheet skill category to a template skills placeholder. */
export function skillPlaceholderForCategory(category: string): SkillPlaceholder {
  const key = category.trim().toLowerCase();
  const exact = SKILL_CATEGORY_TO_PLACEHOLDER[key];
  if (exact) return exact;
  if (/\blang/.test(key)) return "{{SKILLS_LANGUAGES}}";
  if (/front|mobile|ui|ux|design/.test(key)) return "{{SKILLS_FRONTEND}}";
  if (/back|api|server|infrastructure|cloud|devops/.test(key)) return "{{SKILLS_BACKEND}}";
  if (/\bdata|sql|database|analytics|warehouse/.test(key)) return "{{SKILLS_DATA}}";
  if (/qual|qa|test|automation|security/.test(key)) return "{{SKILLS_QUALITY}}";
  return "{{SKILLS_FRONTEND}}";
}
