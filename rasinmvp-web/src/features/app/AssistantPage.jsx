import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { appRequest } from './client';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { useAppData } from './data';
import { useCustomer } from './useCustomer';
import './support-pages.css';

export default function AssistantPage() {
  const history = useAppData('assistantHistory');
  const { readOnly } = useCustomer();
  const [question, setQuestion] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [messages, setMessages] = useState(null);
  const conversation = useRef(null);
  const input = useRef(null);
  const thread = messages ?? [...(history.data?.data ?? [])].sort((a,b) => a.created_at.localeCompare(b.created_at) || a.id-b.id);
  useEffect(() => {
    if (conversation.current) conversation.current.scrollTop = conversation.current.scrollHeight;
  }, [messages, history.data]);
  async function send(event) {
    event.preventDefault();
    if (readOnly || busy || !question.trim()) return;
    setBusy(true); setError('');
    try {
      const reply = await appRequest('assistantSend', { question: question.trim() });
      setMessages(previous => [...(previous ?? thread), ...reply.messages]);
      setQuestion(''); window.dispatchEvent(new Event('customer-data-changed'));
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not send your question. Please try again.'); }
    finally { setBusy(false); }
  }
  return <div className="support-page assistant-workspace"><header className="page-title"><div><h1>AI Assistant</h1><p className="muted">Ask about your approved books. The assistant currently uses a demo responder.</p></div></header>
    <SampleNotice endpoint="assistantHistory" /><CustomerState loading={history.loading} error={history.error} retry={history.reload} />
    {history.data && (!history.data.available ? <section className="card support-empty"><h2>Ask once you have data</h2><p>Import and approve some transactions, then ask about your income, expenses and taxes.</p><Link to="/app/import">Import transactions</Link></section> : <>
      <section ref={conversation} tabIndex={0} className="card support-chat" aria-label="Conversation" aria-live="polite">{thread.length === 0 ? <div className="support-empty"><h2>What would you like to know?</h2><p>Start with a question about your approved transactions.</p><div className="assistant-prompts">{['How much have I spent on software?', 'Which transactions did I approve?'].map(prompt=><button key={prompt} type="button" disabled={readOnly} onClick={()=>{setQuestion(prompt);input.current?.focus();}}>{prompt}</button>)}</div></div> : thread.map(message => <article key={message.id} className={`support-message support-message-${message.role}`}><strong>{message.role === 'user' ? 'You' : 'Rasin · Demo reply'}</strong><p>{message.content}</p>{message.source && <small className="muted">Based on {message.source.approved_transaction_count} approved transactions · {message.source.from} to {message.source.to}</small>}</article>)}</section>
      <form className="card support-form" onSubmit={send}><label htmlFor="assistant-question">Your question</label><textarea ref={input} id="assistant-question" rows={2} maxLength={2000} required value={question} disabled={readOnly || busy} onChange={event => setQuestion(event.target.value)} placeholder="Ask about your books" />{error && <p role="alert" className="form-error">{error}</p>}<div className="support-actions"><p className="muted">Answers do not change your books.</p><ActionButton type="submit" disabled={busy || !question.trim()}>{busy ? 'Sending…' : 'Send question'}</ActionButton></div></form>
    </>)}
  </div>;
}
