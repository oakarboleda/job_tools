import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { cardClass, dangerButtonClass, inputClass, primaryButtonClass, secondaryButtonClass, selectClass } from '../../Components/styles';
import type {
    BulletRow, ContentLibrary, EmploymentRow, JobTitleRow, KeywordRow, SkillRow, SummaryRow,
} from '../../resume/library-types';

type Field<Row> = [keyof Row, string, 'multiline'?];
type LibraryTab = 'employment' | 'skills' | 'keywords' | 'summaries' | 'jobTitles';

const tabs: { key: LibraryTab; label: string }[] = [
    { key: 'employment', label: 'Employment' },
    { key: 'skills', label: 'Skills' },
    { key: 'keywords', label: 'Keywords' },
    { key: 'summaries', label: 'Summaries' },
    { key: 'jobTitles', label: 'Job titles' },
];

const employmentFields: Field<EmploymentRow>[] = [
    ['company', 'Company'], ['originalTitle', 'Original title'], ['start', 'Start'], ['end', 'End'],
    ['location', 'Location'], ['employmentType', 'Employment type'], ['status', 'Status'], ['source', 'Source'],
    ['documentation', 'Documentation'], ['reviewNotes', 'Review notes', 'multiline'],
];
const bulletFields: Field<BulletRow>[] = [
    ['existingBullet', 'Bullet', 'multiline'], ['metricsOutcomes', 'Metrics and outcomes'],
    ['status', 'Status'], ['source', 'Source'], ['sourceLocation', 'Source location'],
    ['documentation', 'Documentation'], ['reviewNotes', 'Review notes', 'multiline'],
];
const skillFields: Field<SkillRow>[] = [
    ['skill', 'Skill'], ['category', 'Category'], ['lastUsed', 'Last used'], ['verified', 'Verified'],
    ['source', 'Source'], ['reviewNotes', 'Review notes', 'multiline'],
];
const keywordFields: Field<KeywordRow>[] = [
    ['primaryKeyword', 'Primary keyword'], ['alternateTerminology', 'Alternate terminology'],
    ['category', 'Category'], ['status', 'Status'], ['source', 'Source'],
];
const summaryFields: Field<SummaryRow>[] = [
    ['summary', 'Summary', 'multiline'], ['focus', 'Focus'], ['status', 'Status'], ['source', 'Source'],
    ['reviewNotes', 'Review notes', 'multiline'],
];
const titleFields: Field<JobTitleRow>[] = [
    ['jobTitle', 'Job title'], ['approved', 'Approved'], ['evidence', 'Evidence'],
    ['reviewNotes', 'Review notes', 'multiline'],
];

let nextDraftId = 0;

function createRow<Row>(idField: keyof Row, fields: Field<Row>[], defaults: Partial<Row> = {}): Row {
    return {
        ...Object.fromEntries(fields.map(([field]) => [field, ''])),
        [idField]: `draft-${++nextDraftId}`,
        ...defaults,
    } as Row;
}

function RowFields<Row extends { [Key in keyof Row]: string }>({
    row, fields, onChange,
}: { row: Row; fields: Field<Row>[]; onChange: (row: Row) => void }) {
    return (
        <div className="grid gap-3 sm:grid-cols-2">
            {fields.map(([key, label, multiline], index) => (
                <label key={String(key)} className={multiline ? 'text-sm sm:col-span-2' : 'text-sm'}>
                    <span className="mb-1 block font-medium text-slate-700">{label}</span>
                    {multiline ? (
                        <textarea className={inputClass} rows={3} maxLength={6000} value={row[key]}
                            required={index === 0} onChange={(event) => onChange({ ...row, [key]: event.target.value })} />
                    ) : (
                        <input className={inputClass} maxLength={6000} value={row[key]}
                            required={index === 0} onChange={(event) => onChange({ ...row, [key]: event.target.value })} />
                    )}
                </label>
            ))}
        </div>
    );
}

function Rows<Row extends { [Key in keyof Row]: string }>({
    rows, idField, fields, label, add, update, remove, children,
}: {
    rows: Row[];
    idField: keyof Row;
    fields: Field<Row>[];
    label: string;
    add: () => void;
    update: (row: Row) => void;
    remove: (id: string) => void;
    children?: (row: Row) => ReactNode;
}) {
    return (
        <div className="space-y-3">
            {rows.map((row) => (
                <details key={row[idField]} open={row[idField].startsWith('draft-') || undefined}
                    className="rounded-lg border border-slate-200 bg-white">
                    <summary className="cursor-pointer px-4 py-3 text-sm font-medium text-slate-800">
                        {row[fields[0][0]] || `New ${label}`}
                    </summary>
                    <div className="space-y-4 border-t border-slate-100 p-4">
                        <RowFields row={row} fields={fields} onChange={update} />
                        {children?.(row)}
                        <button type="button" className={dangerButtonClass} onClick={() => remove(row[idField])}>
                            Remove {label}
                        </button>
                    </div>
                </details>
            ))}
            <button type="button" className={secondaryButtonClass} onClick={add}>Add {label}</button>
        </div>
    );
}

export default function LibraryEditor({
    library, change, save, dirty, disabled, saving, error, reload,
}: {
    library: ContentLibrary;
    change: (library: ContentLibrary) => void;
    save: () => void;
    dirty: boolean;
    disabled: boolean;
    saving: boolean;
    error: string;
    reload?: () => void;
}) {
    const [tab, setTab] = useState<LibraryTab>('employment');

    function setRows<Section extends keyof ContentLibrary>(section: Section, rows: ContentLibrary[Section]) {
        change({ ...library, [section]: rows });
    }

    function removeBullet(bulletId: string) {
        change({
            ...library,
            bullets: library.bullets.filter((row) => row.bulletId !== bulletId),
            bulletKeywords: library.bulletKeywords.filter((row) => row.bulletId !== bulletId),
        });
    }

    function removeEmployment(employerId: string) {
        const removedBullets = new Set(library.bullets.filter((row) => row.employerId === employerId).map((row) => row.bulletId));
        change({
            ...library,
            employment: library.employment.filter((row) => row.employerId !== employerId),
            bullets: library.bullets.filter((row) => !removedBullets.has(row.bulletId)),
            bulletKeywords: library.bulletKeywords.filter((row) => !removedBullets.has(row.bulletId)),
        });
    }

    function removeKeyword(keywordId: string) {
        change({
            ...library,
            keywords: library.keywords.filter((row) => row.id !== keywordId),
            bulletKeywords: library.bulletKeywords.filter((row) => row.keywordId !== keywordId),
        });
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        save();
    }

    function bulletKeywords(bullet: BulletRow) {
        const mappings = library.bulletKeywords.filter((row) => row.bulletId === bullet.bulletId);
        const available = library.keywords.filter((keyword) => !mappings.some((row) => row.keywordId === keyword.id));

        return (
            <div className="space-y-2">
                <h4 className="text-sm font-medium text-slate-700">Linked keywords</h4>
                {mappings.map((mapping) => (
                    <div key={mapping.keywordId} className="flex flex-wrap items-center gap-2">
                        <span className="text-sm">{library.keywords.find((row) => row.id === mapping.keywordId)?.primaryKeyword}</span>
                        <input aria-label="Mapping status" className={`${inputClass} max-w-36`} value={mapping.mappingStatus}
                            onChange={(event) => setRows('bulletKeywords', library.bulletKeywords.map((row) =>
                                row === mapping ? { ...row, mappingStatus: event.target.value } : row))} />
                        <input aria-label="Mapping source" className={`${inputClass} max-w-48`} value={mapping.source}
                            onChange={(event) => setRows('bulletKeywords', library.bulletKeywords.map((row) =>
                                row === mapping ? { ...row, source: event.target.value } : row))} />
                        <button type="button" className={dangerButtonClass}
                            onClick={() => setRows('bulletKeywords', library.bulletKeywords.filter((row) => row !== mapping))}>
                            Unlink
                        </button>
                    </div>
                ))}
                {available.length > 0 && (
                    <select aria-label="Link a keyword" className={selectClass} value="" onChange={(event) => {
                        const keyword = available.find((row) => row.id === event.target.value);
                        if (keyword) {
                            setRows('bulletKeywords', [...library.bulletKeywords, {
                                bulletId: bullet.bulletId, keywordId: keyword.id, keyword: keyword.primaryKeyword,
                                mappingStatus: 'approved', source: '',
                            }]);
                        }
                    }}>
                        <option value="">Link a keyword</option>
                        {available.map((row) => <option key={row.id} value={row.id}>{row.primaryKeyword || 'Untitled keyword'}</option>)}
                    </select>
                )}
                {library.keywords.length === 0 && <p className="text-sm text-slate-500">Add keywords in the Keywords section to link them here.</p>}
            </div>
        );
    }

    return (
        <form noValidate onSubmit={submit} className={`${cardClass} space-y-4 p-5`}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-base font-semibold text-slate-900">Profile library</h2>
                <button type="submit" className={primaryButtonClass} disabled={disabled || !dirty}>
                    {saving ? 'Saving…' : 'Save library'}
                </button>
            </div>
            <nav aria-label="Profile library sections" className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
                {tabs.map(({ key, label }) => (
                    <button key={key} type="button" aria-pressed={tab === key} onClick={() => setTab(key)}
                        className={`${secondaryButtonClass} ${tab === key ? 'border-indigo-300 bg-indigo-50 text-indigo-700' : ''}`}>
                        {label} ({library[key].length})
                    </button>
                ))}
            </nav>
            {error && (
                <div className="space-y-2" role="alert">
                    <p className="text-sm text-red-700">{error}</p>
                    {reload && (
                        <button type="button" className={secondaryButtonClass} onClick={reload} disabled={disabled}>
                            Discard draft and reload library
                        </button>
                    )}
                </div>
            )}
            <fieldset disabled={disabled} className="min-w-0">
                {tab === 'employment' && (
                    <Rows rows={library.employment} idField="employerId" fields={employmentFields} label="employment"
                        add={() => setRows('employment', [...library.employment, createRow('employerId', employmentFields, { status: 'approved' })])}
                        update={(edited) => setRows('employment', library.employment.map((row) => row.employerId === edited.employerId ? edited : row))}
                        remove={removeEmployment}>
                        {(employment) => (
                            <div className="space-y-2 rounded-lg bg-slate-50 p-3">
                                <h3 className="text-sm font-semibold text-slate-800">Bullets</h3>
                                <Rows rows={library.bullets.filter((row) => row.employerId === employment.employerId)}
                                    idField="bulletId" fields={bulletFields} label="bullet"
                                    add={() => setRows('bullets', [...library.bullets, createRow('bulletId', bulletFields, {
                                        employerId: employment.employerId, status: 'approved',
                                    })])}
                                    update={(edited) => setRows('bullets', library.bullets.map((row) => row.bulletId === edited.bulletId ? edited : row))}
                                    remove={removeBullet}>
                                    {bulletKeywords}
                                </Rows>
                            </div>
                        )}
                    </Rows>
                )}
                {tab === 'skills' && (
                    <Rows rows={library.skills} idField="skillId" fields={skillFields} label="skill"
                        add={() => setRows('skills', [...library.skills, createRow('skillId', skillFields, { verified: 'yes' })])}
                        update={(edited) => setRows('skills', library.skills.map((row) => row.skillId === edited.skillId ? edited : row))}
                        remove={(id) => setRows('skills', library.skills.filter((row) => row.skillId !== id))} />
                )}
                {tab === 'keywords' && (
                    <Rows rows={library.keywords} idField="id" fields={keywordFields} label="keyword"
                        add={() => setRows('keywords', [...library.keywords, createRow('id', keywordFields, { status: 'approved' })])}
                        update={(edited) => setRows('keywords', library.keywords.map((row) => row.id === edited.id ? edited : row))}
                        remove={removeKeyword} />
                )}
                {tab === 'summaries' && (
                    <Rows rows={library.summaries} idField="summaryId" fields={summaryFields} label="summary"
                        add={() => setRows('summaries', [...library.summaries, createRow('summaryId', summaryFields, { status: 'approved' })])}
                        update={(edited) => setRows('summaries', library.summaries.map((row) => row.summaryId === edited.summaryId ? edited : row))}
                        remove={(id) => setRows('summaries', library.summaries.filter((row) => row.summaryId !== id))} />
                )}
                {tab === 'jobTitles' && (
                    <Rows rows={library.jobTitles} idField="id" fields={titleFields} label="job title"
                        add={() => setRows('jobTitles', [...library.jobTitles, createRow('id', titleFields, { approved: 'yes' })])}
                        update={(edited) => setRows('jobTitles', library.jobTitles.map((row) => row.id === edited.id ? edited : row))}
                        remove={(id) => setRows('jobTitles', library.jobTitles.filter((row) => row.id !== id))} />
                )}
            </fieldset>
        </form>
    );
}
