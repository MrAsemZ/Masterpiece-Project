import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowDown, ArrowUpRight, BookOpenCheck, Layers, MessageCircleQuestion, Send, Sparkles, Tags } from 'lucide-react';
import { appRequest } from './client';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { useAppData } from './data';
import { useCustomer } from './useCustomer';
import './support-pages.css';
import './assistant.css';

const examples = [
  { Icon: BookOpenCheck, label: 'Review', text: 'How do I review a software subscription?' },
  { Icon: Tags, label: 'Rules', text: 'How do category suggestions and auto-approval rules work?' },
  { Icon: Layers, label: 'Bookkeeping', text: 'How is a book expense different from a deduction?' },
];

function Examples({ choose, disabled, thread }) {
  const options = examples.filter(({ text }) => !thread.some(item => item.content === text));
  if (!options.length) return null;
  const buttons = <div className="ask-examples">
    {options.map(({ Icon, label, text }) => <button key={label} type="button" disabled={disabled} onClick={() => choose(text)}>
      <span><Icon size={17} aria-hidden="true" />{label}<ArrowUpRight size={16} aria-hidden="true" /></span>
      {text}
    </button>)}
  </div>;
  if (!thread.length) return buttons;
  return <details className="ask-more">
    <summary>Try an example</summary>
    {buttons}
  </details>;
}

function Conversation({ thread, choose, disabled, more, loadOlder, loadingOlder }) {
  const log = useRef(null);
  const [away, setAway] = useState(false);
  const latest = thread.at(-1)?.id;
  const first = thread[0]?.id;
  const previousHeight = useRef(null);

  useEffect(() => {
    if (log.current && previousHeight.current !== null) {
      log.current.scrollTop += log.current.scrollHeight - previousHeight.current;
      previousHeight.current = null;
    }
  }, [first]);

  useEffect(() => {
    if (log.current && !away) log.current.scrollTop = log.current.scrollHeight;
  }, [latest, away]);

  if (!thread.length) return <div className="ask-welcome">
    <span className="ask-symbol"><Sparkles size={28} aria-hidden="true" /></span>
    <h2>What would you like to know?</h2>
    <p>Start with an example and edit it before sending.</p>
    <Examples thread={thread} choose={choose} disabled={disabled} />
  </div>;

  return <div className="ask-history">
    <section ref={log} className="ask-log" role="log" tabIndex={0} aria-label="Conversation" onScroll={event => {
      const { scrollHeight, scrollTop, clientHeight } = event.currentTarget;
      setAway(scrollHeight - scrollTop - clientHeight > 16);
    }}>
      {more && <button type="button" className="button button-secondary" disabled={loadingOlder} onClick={() => {
        previousHeight.current = log.current.scrollHeight;
        setAway(true);
        void loadOlder();
      }}>{loadingOlder ? 'Loading…' : 'Load earlier messages'}</button>}
      {thread.map(message => <article key={message.id} className={'ask-message ask-' + message.role}>
        {message.role === 'assistant' && <Sparkles size={18} aria-hidden="true" />}
        <div>
          <strong>{message.role === 'user' ? 'You' : message.provider === 'gemini' ? 'Rasin · Gemini' : message.provider === 'demo' ? 'Rasin · Demo reply' : 'Rasin · Provider unavailable'}</strong>
          <p>{message.content}</p>
        </div>
      </article>)}
    </section>
    {away && <button type="button" className="ask-jump" onClick={() => {
      setAway(false);
      log.current.focus({ preventScroll: true });
    }}><ArrowDown size={15} aria-hidden="true" /> Jump to latest</button>}
  </div>;
}

function confirmedPair(messages) {
  return Array.isArray(messages) && messages.length === 2
    && messages[0]?.role === 'user' && messages[1]?.role === 'assistant'
    && ['demo', 'gemini'].includes(messages[1].provider)
    && messages[0].id !== messages[1].id
    && messages.every(message => message.id && typeof message.content === 'string' && message.content.trim());
}

export default function AssistantPage() {
  const history = useAppData('assistantHistory');
  const { readOnly } = useCustomer();
  const [question, setQuestion] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [messages, setMessages] = useState([]);
  const [older, setOlder] = useState([]);
  const [hasMore, setHasMore] = useState(null);
  const [loadingOlder, setLoadingOlder] = useState(false);
  const input = useRef(null);
  const usesGemini = history.data?.provider === 'gemini';
  const canAsk = !readOnly && (usesGemini || history.data?.provider === 'demo');
  const recent = history.data?.data ?? [];
  const thread = [...new Map([...older, ...recent, ...messages].map(message => [message.id, message])).values()]
    .sort((a, b) => a.id - b.id);

  async function loadOlder() {
    if (loadingOlder || !thread.length) return;
    setLoadingOlder(true);
    setError('');
    try {
      const result = await appRequest('assistantHistory', undefined, { before_id: thread[0].id });
      setOlder(value => [...result.data, ...value]);
      setHasMore(result.current_page < result.last_page);
    } catch {
      setError('Could not load earlier messages. Try again.');
    } finally {
      setLoadingOlder(false);
    }
  }

  function choose(text) {
    setQuestion(text);
    input.current.focus();
  }

  async function send(event) {
    event.preventDefault();
    if (!canAsk || busy || !question.trim()) return;
    setBusy(true);
    setError('');
    try {
      const reply = await appRequest('assistantSend', { question: question.trim() });
      if (!confirmedPair(reply?.messages) || reply.messages.some(item => thread.some(old => old.id === item.id))) {
        throw new Error('Could not confirm the reply. Reload your history before sending again.');
      }
      setMessages([...thread, ...reply.messages]);
      setQuestion('');
      window.dispatchEvent(new Event('customer-data-changed'));
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not send your question. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  return <div className="support-page ask-page">
    <header className="page-title"><div><h1>AI Assistant</h1><p className="muted">Ask about categories, transaction reviews and bookkeeping basics.</p></div></header>
    <SampleNotice endpoint="assistantHistory" />
    <CustomerState loading={history.loading} error={history.error} retry={history.reload} />
    {history.data && (!history.data.available ? <section className="card ask-welcome">
      <span className="ask-symbol"><MessageCircleQuestion size={28} aria-hidden="true" /></span>
      <h2>Approve your first transaction</h2>
      <p>After your first approval, you can ask a general bookkeeping question.</p>
      <div className="support-actions"><Link to="/app/import">Import transactions</Link><Link to="/app/review">Open review queue</Link></div>
    </section> : <section className="card ask-panel" aria-label="Ask Rasin">
      <Conversation thread={thread} choose={choose} disabled={!canAsk || busy}
        more={hasMore ?? history.data.last_page > 1} loadOlder={loadOlder} loadingOlder={loadingOlder} />
      <form className="ask-compose" onSubmit={send}>
        <div className="ask-heading">
          <label htmlFor="assistant-question">Your question</label>
          <span className="ask-provider"><Sparkles size={14} aria-hidden="true" />{usesGemini ? 'Gemini' : history.data.provider === 'demo' ? 'Demo reply' : 'Provider unavailable'}</span>
        </div>
        <p className="muted" id="ask-limit">{usesGemini ? 'Gemini receives only your current question. Leave out personal and financial details.' : history.data.provider === 'demo' ? 'Practice with a demo reply. No question is sent to an AI provider.' : 'The assistant is currently unavailable.'} The assistant cannot see your books, read earlier messages or take actions.</p>
        {!!thread.length && <Examples thread={thread} choose={choose} disabled={!canAsk || busy} />}
        <div className="ask-input">
          <textarea ref={input} id="assistant-question" rows={2} maxLength={2000} aria-describedby="ask-limit" required value={question} disabled={!canAsk} readOnly={busy}
            onChange={event => setQuestion(event.target.value)} placeholder="Ask a bookkeeping question" />
          <div className="ask-send">
            <span className="muted" role="status">{busy ? 'Waiting for a reply…' : 'Check answers before acting.'}</span>
            <ActionButton type="submit" variant="primary" disabled={!canAsk || busy || !question.trim()}><Send size={16} aria-hidden="true" />{busy ? 'Sending…' : 'Send question'}</ActionButton>
          </div>
        </div>
        {error && <p role="alert" className="form-error">{error}</p>}
      </form>
    </section>)}
  </div>;
}
