import { useEffect, useState } from 'react';
import { api } from './api';
import { navigate, useRoute } from './router';
import { Btn, Empty, ErrorBox, Icon, Pager, Spinner, useDebounced, useLoad, usePaged } from './ui';

/* Searchable record explorer (left) + detail workspace (right). On phones the list is shown first,
   and selecting a record opens the detail with a Back button. The selected id lives in the URL: /app/<page>/<id>. */
export default function MasterDetail({
  page, title, subtitle, listRoute, detailRoute, idKey, renderItem, renderDetail, filters = [], searchPlaceholder = 'Search',
  headerActions, emptyTitle = 'No records found', emptyText, fixedParams = {}, pageSize = 20, reloadKey = 0, selectLabel = 'Select a record to see its details.', naturalScroll = true,
}) {
  const route = useRoute(); const sel = route.parts[2] || null;
  const [q, setQ] = useState(''); const dq = useDebounced(q);
  const [flt, setFlt] = useState(() => Object.fromEntries(filters.map((f) => [f.key, route.query[f.key] ?? f.default ?? ''])));
  const qs = JSON.stringify(route.query);
  useEffect(() => { // dashboard cards link here with ?status=...
    const next = {}; filters.forEach((f) => { if (route.query[f.key] !== undefined) next[f.key] = route.query[f.key]; });
    if (Object.keys(next).length) setFlt((p) => ({ ...p, ...next }));
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [qs]);
  const list = useLoad(() => api.get(listRoute, { ...fixedParams, ...flt, q: dq }), [listRoute, JSON.stringify(flt), dq, reloadKey, JSON.stringify(fixedParams)]);
  const items = list.data?.items || []; const paged = usePaged(items, pageSize);
  useEffect(() => { paged.setPage(1); }, [dq, JSON.stringify(flt), pageSize, paged.setPage]);
  const detail = useLoad(() => (sel ? api.get(detailRoute, { id: sel }) : Promise.resolve(null)), [sel, detailRoute]);
  const ctx = { reload: detail.reload, reloadList: list.reload, refresh: () => { detail.reload(); list.reload(); }, close: () => navigate('/app/' + page) };
  const opts = (f) => f.options.map((o) => (typeof o === 'string' ? { value: o, label: o } : o));
  return (
    <div className="page">
      <div className="page-h"><div><h1>{title}</h1>{subtitle && <p className="muted">{subtitle}</p>}</div><div className="row gap">{headerActions && headerActions(ctx)}</div></div>
      <div className={'md' + (sel ? ' has-sel' : '') + (naturalScroll ? ' natural-scroll' : '')}>
        <aside className="md-list">
          <div className="md-tools">
            <div className="search"><Icon name="search" size={16} /><input value={q} onChange={(e) => setQ(e.target.value)} placeholder={searchPlaceholder} aria-label="Search" /></div>
            {filters.length > 0 && <div className="md-filters">{filters.map((f) => (
              <select key={f.key} value={flt[f.key] ?? ''} onChange={(e) => setFlt((p) => ({ ...p, [f.key]: e.target.value }))} aria-label={f.label}>
                <option value="">{f.label}: All</option>{opts(f).map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
              </select>))}</div>}
          </div>
          <div className="md-scroll">
            {list.loading && !items.length ? <Spinner /> : list.error ? <ErrorBox error={list.error} onRetry={list.reload} /> : !items.length ? <Empty title={emptyTitle}>{emptyText}</Empty> :
              paged.slice.map((it) => (
                <button key={it[idKey]} className={'md-item' + (String(it[idKey]) === String(sel) ? ' on' : '')} onClick={() => navigate(`/app/${page}/${it[idKey]}`)}>{renderItem(it)}<Icon name="right" size={14} className="chev" /></button>))}
          </div>
          <Pager {...paged} />
        </aside>
        <section className="md-detail">
          {!sel ? <div className="md-placeholder"><Icon name="list" size={30} /><span>{selectLabel}</span></div> : (
            <>
              <button className="md-back btn" onClick={ctx.close}><Icon name="back" size={16} />Back to list</button>
              {detail.loading && !detail.data ? <Spinner /> : detail.error ? <ErrorBox error={detail.error} onRetry={detail.reload} /> : detail.data && renderDetail(detail.data, ctx)}
            </>)}
        </section>
      </div>
    </div>
  );
}

export function DetailHeader({ media, title, subtitle, badges, actions }) {
  return (
    <header className="dh">
      {media}
      <div className="dh-t"><h2>{title}</h2>{subtitle && <p className="muted">{subtitle}</p>}{badges && <div className="row gap wrap">{badges}</div>}</div>
      {actions && <div className="dh-a row gap wrap">{actions}</div>}
    </header>
  );
}
export const ActionBtn = Btn;
