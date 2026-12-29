import { useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Mail, Copy } from 'lucide-react';

const contactAddress = (import.meta.env.VITE_CONTACT_EMAIL || '').trim();

export function ContactPage() {
  const request = new URLSearchParams(window.location.search).get('topic');
  const [topic, setTopic] = useState(request === 'phone' ? 'Sign-in help' : request === 'closure' ? 'Account closure' : 'General question');
  const [message, setMessage] = useState('');
  const [notice, setNotice] = useState('');
  async function prepare(event) {
    event.preventDefault();
    if (contactAddress) {
      window.location.href = 'mailto:' + contactAddress + '?subject=' + encodeURIComponent(topic) + '&body=' + encodeURIComponent(message.trim());
      return;
    }
    try { await navigator.clipboard.writeText(topic + '\n\n' + message.trim()); setNotice('Message copied. No message has been sent.'); }
    catch { setNotice('Select and copy your message below.'); }
  }
  return <div className="press-interior"><header><h1>Contact Rasin</h1><p>Questions about your account, your books, or how Rasin works?</p></header>
    <div className="press-split"><section><Mail/><h2>Get in touch</h2>{contactAddress ? <a href={'mailto:' + contactAddress}>{contactAddress}</a> : <p>Our public support address is pending. You can prepare and copy a message here.</p>}<p>For product guidance, visit <Link to="/about">About Rasin</Link>.</p></section>
      <form className="press-form" onSubmit={prepare}><label>Topic<select value={topic} onChange={e=>{setTopic(e.target.value);setNotice('');}}>{['General question','Account and billing','Bank connections','Privacy','Sign-in help','Account closure'].map(item=><option key={item}>{item}</option>)}</select></label><label>Your message<textarea required rows={5} value={message} onChange={e=>{setMessage(e.target.value);setNotice('');}} /></label>
        <button className="press-button" disabled={!message.trim()}>{contactAddress ? <><Mail size={16}/>Open email app</> : <><Copy size={16}/>Copy message</>}</button><p role="status">{notice}</p></form></div></div>;
}

export function AboutPage() {
  return <div className="press-interior"><header><h1>About Rasin</h1><p>Bookkeeping for independent businesses, one reviewed transaction at a time.</p></header>
    <div className="press-split"><h2>How your books come together</h2><div className="press-prose"><p>Bring in transactions from a linked bank or a CSV. Rasin suggests a category and shows the reasoning behind it. You decide which category belongs in your books.</p><p>For example, a software subscription arrives as pending. Check the suggested category, correct it if needed, then approve it to see the expense in your books.</p><Link className="text-action" to="/#review-demo">Try a sample transaction <ArrowRight size={16}/></Link></div></div></div>;
}

const legalPages = {
  privacy: { title: 'Privacy Policy', sections: [
    ['Account information', 'Account information: name, email, business name.'],
    ['Transaction review', 'AI results: the category the AI suggested and the category you approved.'],
    ['Payments', 'Billing is handled by Stripe. We do not store your full card details. See Stripe’s privacy policy for their practices.'],
  ]},
  terms: { title: 'Terms of Service', sections: [
    ['Your responsibilities', 'Review every AI suggestion before approving. Ensure your uploaded CSVs are accurate and complete.'],
    ['Subscription', 'Plan prices are $25 USD per month and $300 USD per year.'],
    ['Federal tax estimates', 'File and pay your actual taxes on time. Rasin’s estimates do not replace IRS forms or deadlines.'],
  ]},
};

export function LegalPage({ page }) {
  const document = legalPages[page];
  return <div className="press-interior"><header><h1>{document?.title || 'Legal'}</h1><p>{document ? 'Selected excerpts from the Rasin draft. Final policy text is pending review.' : 'Read the current privacy and subscription terms drafts.'}</p></header>
    <div className="press-split"><nav className="legal-nav" aria-label="Legal documents">{Object.entries(legalPages).map(([key,item])=><Link aria-current={key===page?'page':undefined} key={key} to={'/'+key}>{item.title}<ArrowRight size={16}/></Link>)}</nav>
      <div className="press-prose">{document ? document.sections.map(([title,body])=><section key={title}><h2>{title}</h2><p>{body}</p></section>) : <section><h2>Questions about your data?</h2><Link to="/contact">Contact Rasin</Link></section>}</div></div></div>;
}
