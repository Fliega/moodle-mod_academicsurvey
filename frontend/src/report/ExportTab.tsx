import {useState} from 'react';
import {SelectField} from '../builder/fields';
import {useStrings} from '../strings';
import type {Filter, Overview} from './client';
import {CONTENTS, exportFields, FORMATS, VALUES, type ExportChoice} from './exports';

interface Props {
    overview: Overview;
    filter: Filter;
    cmid: number;
    /** Address of the page that sends the file. */
    url: string;
    sesskey: string;
}

/** A plain form, so the browser downloads the file by itself. */
export function ExportTab({overview, filter, cmid, url, sesskey}: Props) {
    const t = useStrings();
    const [choice, setChoice] = useState<ExportChoice>({format: 'xlsx', content: 'responses', values: 'labels'});
    const {status, limit, named} = overview;
    const {format, content, values} = choice;
    const isTable = format !== 'pdf';
    // The filters have no effect on the tables of surveys without names, so only the summary can have too few responses.
    const isReady = status === 'ready' || (status === 'few' && isTable && !named && overview.total >= limit);
    if (status === 'empty') {
        return <p className="alert alert-info">{t('report:empty')}</p>;
    }
    return (
        <form method="post" action={url}>
            {Object.entries({id: cmid, sesskey, ...exportFields(choice, filter, named)}).map(([name, value]) => (
                <input key={name} type="hidden" name={name} value={value} />
            ))}
            <div className="as:mb-3 as:flex as:flex-wrap as:gap-3">
                <SelectField
                    label={t('report:export_format')} value={format}
                    items={FORMATS.map(id => ({id, name: t(`report:export_format_${id}`)}))}
                    onChange={id => setChoice({...choice, format: id})}
                />
                {format === 'csv' && (
                    <SelectField
                        label={t('report:export_content')} value={content}
                        items={CONTENTS.map(id => ({id, name: t(`report:export_${id}`)}))}
                        onChange={id => setChoice({...choice, content: id})}
                    />
                )}
                {(format === 'xlsx' || (format === 'csv' && content === 'responses')) && (
                    <SelectField
                        label={t('report:export_values')} value={values}
                        items={VALUES.map(id => ({id, name: t(`report:export_values_${id}`)}))}
                        onChange={id => setChoice({...choice, values: id})}
                    />
                )}
            </div>
            {isTable && <p>{t(named ? 'report:export_named' : 'report:export_anonymous')}</p>}
            {isTable && !named && <p>{t('report:export_all')}</p>}
            {!isReady && (
                <p className="alert alert-info">
                    {t(Object.values(filter).some(Boolean) ? 'report:fewfiltered' : 'report:fewresponses', limit)}
                </p>
            )}
            <button type="submit" className="btn btn-primary" disabled={!isReady}>{t('report:export')}</button>
        </form>
    );
}
