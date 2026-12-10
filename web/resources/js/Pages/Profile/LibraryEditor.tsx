import { useState } from 'react';
import type { FormEvent, ReactNode, SyntheticEvent } from 'react';
import { cardClass, dangerButtonClass, inputClass, primaryButtonClass, secondaryButtonClass, selectClass } from '../../Components/styles';
import { isHidden } from '../../resume/approval';
import type {
    BulletKeywordRow, BulletRow, ContentLibrary, EmploymentRow, JobTitleRow, KeywordRow, SkillRow, SummaryRow,
} from '../../resume/library-types';
import { sortEmploymentByDate, sortSkillsByDate } from '../../resume/library-sort';

function LinkedKeywordsEditor({
    bullet,
    mappings,
    available,
    keywords,
    onUpdateMapping,
    onUnlink,
    onLinkExisting,
    onAddNew,
}: {
    bullet: BulletRow;
    mappings: BulletKeywordRow[];
    available: KeywordRow[];
    keywords: KeywordRow[];
    onUpdateMapping: (mapping: BulletKeywordRow, patch: Partial<BulletKeywordRow>) => void;
    onUnlink: (mapping: BulletKeywordRow) => void;
    onLinkExisting: (keyword: KeywordRow) => void;
    onAddNew: (value: string) => boolean;
}) {
    const [draft, setDraft] = useState('');

    return (
        <div className="space-y-2">
            <h4 className="text-sm font-medium text-slate-700">Linked keywords</h4>
            {mappings.map((mapping) => (
                <div key={mapping.keywordId} className="flex flex-wrap items-center gap-2">
                    <span className="text-sm">{keywords.find((row) => row.id === mapping.keywordId)?.primaryKeyword}</span>
                    <input
                        aria-label="Mapping status"
                        className={`${inputClass} max-w-36`}
                        value={mapping.mappingStatus}
                        onChange={(event) => onUpdateMapping(mapping, { mappingStatus: event.target.value })}
                    />
                    <input
                        aria-label="Mapping source"
                        className={`${inputClass} max-w-48`}
                        value={mapping.source}
                        onChange={(event) => onUpdateMapping(mapping, { source: event.target.value })}
                    />
                    <button type="button" className={dangerButtonClass} onClick={() => onUnlink(mapping)}>
                        Unlink
                    </button>
                </div>
            ))}
            <div className="space-y-2 rounded-md border border-slate-200 bg-slate-50 p-3">
                <select
                    aria-label="Link a keyword"
                    className={selectClass}
                    value=""
                    disabled={available.length === 0}
                    onChange={(event) => {
                        const keyword = available.find((row) => row.id === event.target.value);
                        if (keyword) {
                            onLinkExisting(keyword);
                        }
                    }}
                >
                    <option value="">
                        {available.length > 0 ? 'Link an existing keyword' : 'No unused keywords to link'}
                    </option>
                    {available.map((row) => (
                        <option key={row.id} value={row.id}>{row.primaryKeyword || 'Untitled keyword'}</option>
                    ))}
                </select>
                <div className="flex flex-wrap items-end gap-2">
                    <label className="min-w-[12rem] flex-1 text-sm">
                        <span className="mb-1 block font-medium text-slate-700">Add a new keyword</span>
                        <input
                            className={inputClass}
                            maxLength={6000}
                            placeholder="e.g. TypeScript"
                            aria-label={`New keyword for ${bullet.existingBullet || 'bullet'}`}
                            value={draft}
                            onChange={(event) => setDraft(event.target.value)}
                            onKeyDown={(event) => {
                                if (event.key !== 'Enter') {
                                    return;
                                }
                                event.preventDefault();
                                if (onAddNew(draft)) {
                                    setDraft('');
                                }
                            }}
                        />
                    </label>
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        onClick={() => {
                            if (onAddNew(draft)) {
                                setDraft('');
                            }
                        }}
                    >
                        Add & link
                    </button>
                </div>
            </div>
        </div>
    );
}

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
    ['location', 'Location'], ['employmentType', 'Employment type'], ['source', 'Source'],
    ['documentation', 'Documentation'], ['reviewNotes', 'Review notes', 'multiline'],
];
const bulletFields: Field<BulletRow>[] = [
    ['existingBullet', 'Bullet', 'multiline'], ['metricsOutcomes', 'Metrics and outcomes'],
    ['source', 'Source'], ['sourceLocation', 'Source location'],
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

/** Universal show/hide control for Profile library rows. */
function VisibilityToggle({
    shown, onChange, label,
}: {
    shown: boolean;
    onChange: (shown: boolean) => void;
    label: string;
}) {
    return (
        <button type="button" role="switch" aria-checked={shown}
            aria-label={`${shown ? 'Hide' : 'Show'} ${label}`}
            className={`inline-flex shrink-0 items-center gap-1.5 rounded-md border px-2 py-1 text-xs font-medium transition ${
                shown
                    ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                    : 'border-slate-300 bg-white text-slate-600'
            }`}
            onClick={(event) => {
                event.preventDefault();
                event.stopPropagation();
                onChange(!shown);
            }}>
            <span aria-hidden className={`relative h-4 w-7 rounded-full transition ${shown ? 'bg-emerald-500' : 'bg-slate-300'}`}>
                <span className={`absolute top-0.5 left-0.5 h-3 w-3 rounded-full bg-white transition ${shown ? 'translate-x-3' : ''}`} />
            </span>
            {shown ? 'Shown' : 'Hidden'}
        </button>
    );
}

function LibraryDetails({
    title, shown, onShownChange, defaultOpen, children,
}: {
    title: string;
    shown: boolean;
    onShownChange: (shown: boolean) => void;
    defaultOpen?: boolean;
    children: ReactNode;
}) {
    function keepClosedWhenHidden(event: SyntheticEvent<HTMLDetailsElement>) {
        if (!shown) {
            event.currentTarget.open = false;
        }
    }

    return (
        <details open={shown ? defaultOpen || undefined : false} onToggle={keepClosedWhenHidden}
            className={`rounded-lg border ${
                shown
                    ? 'border-slate-200 bg-white'
                    : 'pointer-events-none border-slate-200 bg-slate-100 opacity-55 grayscale'
            }`}>
            <summary className={`flex list-none items-center gap-3 px-4 py-3 text-sm font-medium text-slate-800 [&::-webkit-details-marker]:hidden ${
                shown ? 'cursor-pointer' : 'cursor-default'
            }`}>
                <span className="min-w-0 flex-1">
                    {title}
                    {!shown && <span className="ml-2 font-normal text-slate-500">(hidden)</span>}
                </span>
                <span className="pointer-events-auto">
                    <VisibilityToggle shown={shown} onChange={onShownChange} label={title || 'item'} />
                </span>
            </summary>
            {shown && (
                <div className="space-y-4 border-t border-slate-100 p-4">
                    {children}
                </div>
            )}
        </details>
    );
}

function Rows<Row extends { [Key in keyof Row]: string }>({
    rows, idField, fields, label, add, update, remove, children,
}: {
    rows: Row[];
    idField: keyof Row;
    fields: Field<Row>[];
    label: string;
    add?: () => void;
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
            {add && <button type="button" className={secondaryButtonClass} onClick={add}>Add {label}</button>}
        </div>
    );
}

function EmploymentBullets({
    employment, bullets, update, remove, linkKeywords, add,
}: {
    employment: EmploymentRow;
    bullets: BulletRow[];
    update: (row: BulletRow) => void;
    remove: (id: string) => void;
    linkKeywords: (bullet: BulletRow) => ReactNode;
    add: () => void;
}) {
    const roleBullets = bullets.filter((row) => row.employerId === employment.employerId);

    return (
        <div className="space-y-2 rounded-lg bg-slate-50 p-3">
            <div>
                <h3 className="text-sm font-semibold text-slate-800">Bullets</h3>
                <p className="text-xs text-slate-500">Use the toggle on the right to show or hide each bullet under this company.</p>
            </div>
            <div className="space-y-3">
                {roleBullets.map((bullet) => {
                    const shown = !isHidden(bullet.status);
                    return (
                        <LibraryDetails
                            key={bullet.bulletId}
                            title={bullet.existingBullet || 'New bullet'}
                            shown={shown}
                            onShownChange={(next) => update({ ...bullet, status: next ? 'approved' : 'hidden' })}
                            defaultOpen={bullet.bulletId.startsWith('draft-')}>
                            <RowFields row={bullet} fields={bulletFields} onChange={update} />
                            {linkKeywords(bullet)}
                            <button type="button" className={dangerButtonClass} onClick={() => remove(bullet.bulletId)}>
                                Remove bullet
                            </button>
                        </LibraryDetails>
                    );
                })}
                <button type="button" className={secondaryButtonClass} onClick={add}>Add bullet</button>
            </div>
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

    function linkKeywordToBullet(bullet: BulletRow, keyword: KeywordRow) {
        if (library.bulletKeywords.some((row) => row.bulletId === bullet.bulletId && row.keywordId === keyword.id)) {
            return;
        }
        change({
            ...library,
            bulletKeywords: [...library.bulletKeywords, {
                bulletId: bullet.bulletId,
                keywordId: keyword.id,
                keyword: keyword.primaryKeyword,
                mappingStatus: 'approved',
                source: '',
            }],
        });
    }

    function addAndLinkKeyword(bullet: BulletRow, primaryKeyword: string) {
        const label = primaryKeyword.trim();
        if (!label) {
            return false;
        }
        const existing = library.keywords.find(
            (row) => row.primaryKeyword.trim().toLowerCase() === label.toLowerCase(),
        );
        if (existing) {
            linkKeywordToBullet(bullet, existing);
            return true;
        }
        const keyword = createRow('id', keywordFields, {
            primaryKeyword: label,
            status: 'approved',
        });
        change({
            ...library,
            keywords: [...library.keywords, keyword],
            bulletKeywords: [...library.bulletKeywords, {
                bulletId: bullet.bulletId,
                keywordId: keyword.id,
                keyword: keyword.primaryKeyword,
                mappingStatus: 'approved',
                source: '',
            }],
        });
        return true;
    }

    function bulletKeywords(bullet: BulletRow) {
        const mappings = library.bulletKeywords.filter((row) => row.bulletId === bullet.bulletId);
        const available = library.keywords.filter((keyword) => !mappings.some((row) => row.keywordId === keyword.id));

        return (
            <LinkedKeywordsEditor
                bullet={bullet}
                mappings={mappings}
                available={available}
                keywords={library.keywords}
                onUpdateMapping={(mapping, patch) => setRows('bulletKeywords', library.bulletKeywords.map((row) =>
                    row === mapping ? { ...row, ...patch } : row))}
                onUnlink={(mapping) => setRows('bulletKeywords', library.bulletKeywords.filter((row) => row !== mapping))}
                onLinkExisting={(keyword) => linkKeywordToBullet(bullet, keyword)}
                onAddNew={(value) => addAndLinkKeyword(bullet, value)}
            />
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
                    <div className="space-y-3">
                        {sortEmploymentByDate(library.employment).map((employment) => {
                            const shown = !isHidden(employment.status);
                            return (
                                <LibraryDetails
                                    key={employment.employerId}
                                    title={employment.company || 'New employment'}
                                    shown={shown}
                                    onShownChange={(next) => setRows('employment', sortEmploymentByDate(
                                        library.employment.map((row) => row.employerId === employment.employerId
                                            ? { ...row, status: next ? 'approved' : 'hidden' }
                                            : row),
                                    ))}
                                    defaultOpen={employment.employerId.startsWith('draft-')}>
                                    <RowFields row={employment} fields={employmentFields}
                                        onChange={(edited) => setRows('employment', sortEmploymentByDate(
                                            library.employment.map((row) => row.employerId === edited.employerId ? edited : row),
                                        ))} />
                                    <EmploymentBullets
                                        employment={employment}
                                        bullets={library.bullets}
                                        update={(edited) => setRows('bullets', library.bullets.map((row) =>
                                            row.bulletId === edited.bulletId ? edited : row))}
                                        remove={removeBullet}
                                        linkKeywords={bulletKeywords}
                                        add={() => setRows('bullets', [...library.bullets, createRow('bulletId', bulletFields, {
                                            employerId: employment.employerId, status: 'approved',
                                        })])}
                                    />
                                    <button type="button" className={dangerButtonClass}
                                        onClick={() => removeEmployment(employment.employerId)}>
                                        Remove employment
                                    </button>
                                </LibraryDetails>
                            );
                        })}
                        <button type="button" className={secondaryButtonClass}
                            onClick={() => setRows('employment', [...library.employment, createRow('employerId', employmentFields, { status: 'approved' })])}>
                            Add employment
                        </button>
                    </div>
                )}
                {tab === 'skills' && (
                    <Rows rows={sortSkillsByDate(library.skills)} idField="skillId" fields={skillFields} label="skill"
                        add={() => setRows('skills', [...library.skills, createRow('skillId', skillFields, { verified: 'yes' })])}
                        update={(edited) => setRows('skills', sortSkillsByDate(
                            library.skills.map((row) => row.skillId === edited.skillId ? edited : row),
                        ))}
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
