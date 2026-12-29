import { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { ArrowRight, ChevronDown, Table2, X } from 'lucide-react';
import { money } from './data';

const monthFormat = new Intl.DateTimeFormat('en-US', { month: 'short', year: 'numeric', timeZone: 'UTC' });
const monthName = month => monthFormat.format(new Date(month + '-01T00:00:00Z'));
const amount = value => Number.isFinite(value) ? money(value) : 'Unavailable';

// Intersect the calendar month with the report bounds, including the current UTC cutoff.
// History can include only dates covered by the selected statement.
function historyLink(month, from, through) {
  const [year, number] = month.split('-').map(Number);
  const last = new Date(Date.UTC(year, number, 0)).toISOString().slice(0, 10);
  const start = month + '-01' < from ? from : month + '-01';
  const end = last > through ? through : last;
  if (start > end) return null;
  return '/app/transactions?' + new URLSearchParams({ status: 'approved', from: start, to: end });
}

function MonthBars({ months, pinned, preview, onPreview, onPin }) {
  const strip = useRef(null);
  const values = months.map(row => row.net_profit_cents).filter(Number.isFinite);
  const high = Math.max(0, ...values);
  const low = Math.min(0, ...values);
  const span = high - low;
  const baseline = span ? 100 * high / span : 50;
  const series = months.map(row => row.month + '/' + row.net_profit_cents).join(',');
  const selectedIndex = months.findIndex(row => row.month === pinned);

  useEffect(() => {
    const plot = strip.current;
    const column = plot.children[selectedIndex];
    if (!column) return;
    const viewport = plot.parentElement;
    viewport.scrollLeft = column.offsetLeft + (column.offsetWidth - viewport.clientWidth) / 2;
  }, [selectedIndex, series]);

  function navigate(event, index) {
    const target = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: months.length - 1 }[event.key];
    if (target === undefined) return;
    event.preventDefault();
    strip.current.children[target]?.focus();
  }

  return <div className="month-plot" style={{ '--baseline': baseline + '%' }}>
    <span aria-hidden="true" className="month-axis">$0</span>
    <div className="month-scroll" role="group" aria-label="Monthly profit chart" aria-describedby="month-keys">
      <div className="month-strip" ref={strip} key={series}>
        {months.map(({ month, net_profit_cents: value }, index) => {
          const sign = !Number.isFinite(value) ? 'missing' : value === 0 ? 'zero' : value > 0 ? 'gain' : 'loss';
          const height = span && Number.isFinite(value) ? Math.abs(value) / span * 100 : 0;
          return <button type="button" key={month} className="month-column"
            aria-label={monthName(month) + ', ' + amount(value)}
            aria-pressed={month === pinned} data-preview={preview === month}
            tabIndex={index === Math.max(0, selectedIndex) ? 0 : -1}
            onPointerEnter={event => { if (event.pointerType === 'mouse') onPreview(month); }}
            onPointerLeave={() => onPreview(null)}
            onFocus={() => onPreview(month)} onBlur={() => onPreview(null)}
            onClick={() => onPin(month)} onKeyDown={event => navigate(event, index)}>
            <span aria-hidden="true" className="month-track">
              <span className={'month-mark ' + sign} style={{ height: height + '%' }} />
            </span>
            <span aria-hidden="true" className="month-label">{monthName(month).slice(0, 3)}</span>
          </button>;
        })}
      </div>
    </div>
  </div>;
}

export default function ProfitChart({ months, from, through }) {
  const [params, setParams] = useSearchParams();
  const [preview, setPreview] = useState(null);
  const pinned = months.find(row => row.month === params.get('month'));
  const current = months.find(row => row.month === preview) ?? pinned ?? months.at(-1);
  const history = pinned && historyLink(pinned.month, from, through);

  function pin(month) {
    setPreview(null);
    const next = new URLSearchParams(params);
    if (month) next.set('month', month);
    else next.delete('month');
    setParams(next, { replace: true, preventScrollReset: true });
  }

  return <section className="month-statement" aria-label="Monthly net profit"
    onKeyDown={event => { if (event.key === 'Escape') pin(null); }}>
    <div className="month-heading">
      <h2>Monthly net profit</h2>
      {current && <div className="month-readout">
        <span>{monthName(current.month)}</span>
        <strong>{amount(current.net_profit_cents)}</strong>
      </div>}
    </div>
    {!current ? <p className="empty-line">Monthly figures will appear when your approved books are available.</p> : <>
      <div className="month-legend">
        <span><i className="gain"/>Gain</span><span><i className="loss"/>Loss</span>
        <span><i className="zero"/>Zero</span>
        {months.some(row => !Number.isFinite(row.net_profit_cents)) && <span><i className="missing"/>Unavailable</span>}
      </div>
      <MonthBars months={months} pinned={pinned?.month} preview={preview} onPreview={setPreview} onPin={pin} />
      <p className="muted" id="month-keys">Select a month to pin it. Use ← or → to explore and Esc to clear.</p>
      {pinned && <div className="month-history">
        <div><strong>{monthName(pinned.month)} · {amount(pinned.net_profit_cents)}</strong>
          <p>Transaction history</p>
          {history ? <Link to={history}>View approved transactions <ArrowRight aria-hidden="true" size={16}/></Link>
            : <p>Outside the statement period.</p>}
        </div>
        <button type="button" aria-label="Clear selected month" onClick={() => pin(null)}><X size={18}/></button>
      </div>}
      <details className="monthly-table">
        <summary><Table2 size={16} aria-hidden="true"/>View monthly figures<ChevronDown size={16} aria-hidden="true"/></summary>
        <table aria-label="Monthly net profit values">
          <thead><tr><th scope="col">Month</th><th scope="col">Net profit</th></tr></thead>
          <tbody>{months.map(row => <tr key={row.month}>
            <td data-label="Month">{monthName(row.month)}</td>
            <td data-label="Net profit">{amount(row.net_profit_cents)}</td>
          </tr>)}</tbody>
        </table>
      </details>
    </>}
  </section>;
}
