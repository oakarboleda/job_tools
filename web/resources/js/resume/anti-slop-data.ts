export type AntiSlopSeverity = 'high' | 'medium' | 'low';

export type AntiSlopRule = {
    id: string;
    pattern: string;
    category: string;
    severity: AntiSlopSeverity;
    matchType?: 'phrase' | 'token' | string;
};

export const antiSlopCorpus = {
    rules: [] as AntiSlopRule[],
    technicalAllowlist: [] as string[],
};
