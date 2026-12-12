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
  const usesGemini = history.data?.provider === 'gemini';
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
      if (!Array.isArray(reply?.messages) || reply.messages.length !== 2 ||
          reply.messages.some(message => !message?.id || typeof message.content !== 'string')) {
        throw new Error('Could not confirm the reply. Reload your history before sending again.');
      }
      setMessages(previous => [...(previous ?? thread), ...reply.messages]);
      setQuestion(''); window.dispatchEvent(new Event('customer-data-changed'));
    } catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not send your question. Please try again.'); }
    finally { setBusy(false); }
  }
  return <div className="support-page assistant-workspace"><header className="page-title"><div><h1>AI Assistant</h1><p className="muted">{usesGemini ? 'Gemini receives only your current question. Leave out personal and financial details.' : 'Practice with a demo reply. No question is sent to an AI provider.'}</p></div></header>
    <SampleNotice endpoint="assistantHistory" /><CustomerState loading={history.loading} error={history.error} retry={history.reload} />
    {history.data && (!history.data.available ? <section className="card support-empty"><h2>Ask once you have data</h2><p>Import and approve some transactions, then ask a bookkeeping question.</p><Link to="/app/import">Import transactions</Link></section> : <>
      <section ref={conversation} tabIndex={0} className="card support-chat" aria-label="Conversation" aria-live="polite">{thread.length === 0 ? <div className="support-empty"><h2>What would you like to know?</h2><p>Ask a general question. The assistant cannot see your books or previous questions.</p><div className="assistant-prompts">{['How do I review a software subscription?', 'What is a merchant rule?'].map(prompt=><button key={prompt} type="button" disabled={readOnly} onClick={()=>{setQuestion(prompt);input.current?.focus();}}>{prompt}</button>)}</div></div> : thread.map(message => <article key={message.id} className={`support-message support-message-${message.role}`}><strong>{message.role === 'user' ? 'You' : message.provider === 'gemini' ? 'Rasin · Gemini' : 'Rasin · Demo reply'}</strong><p>{message.content}</p>{message.source && <small className="muted">Based on {message.source.approved_transaction_count} approved transactions · {message.source.from} to {message.source.to}</small>}</article>)}</section>
      <form className="card support-form" onSubmit={send}><label htmlFor="assistant-question">Your question</label><textarea ref={input} id="assistant-question" rows={2} maxLength={2000} required value={question} disabled={readOnly || busy} onChange={event => setQuestion(event.target.value)} placeholder="Ask a bookkeeping question" />{error && <p role="alert" className="form-error">{error}</p>}<div className="support-actions"><p className="muted">Check answers before acting. Your books stay unchanged.</p><ActionButton type="submit" disabled={busy || !question.trim()}>{busy ? 'Sending…' : 'Send question'}</ActionButton></div></form>
    </>)}
  </div>;
}
