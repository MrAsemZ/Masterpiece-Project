import { useEffect, useRef, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { ArrowDownRight, ArrowRight, BookOpen, Check, Menu, RotateCcw } from 'lucide-react';
import ledgerPhoto from '../../assets/rasin-ledger.jpg';
import { useAuth } from '../auth/useAuth';
import Appearance from '../theme/Appearance';
import { ContactPage, LegalPage, AboutPage } from './PublicPages';
import './public.css';

export function Brand() {
  return <Link className="public-brand" to="/"><BookOpen size={28} strokeWidth={1.6} aria-hidden="true" />Rasin</Link>;
}

function ReviewDemo({ buttonRef }) {
  const [approved, setApproved] = useState(false);
  return <div className="review-slip" id="review-demo">
    <div className="slip-heading"><h2>Transaction review</h2><span>Sample data</span></div>
    <div className="slip-line"><strong>Layout App</strong><b>−$24.99</b></div>
    <p>Software &amp; subscriptions</p>
    <div className="slip-action"><button ref={buttonRef} type="button" className="press-button" onClick={() => setApproved(!approved)}>
      {approved ? <><RotateCcw size={15} />Try again</> : <>Approve category<ArrowRight size={15} /></>}
    </button><span role="status">{approved && <><Check size={16} /> Approved</>}</span></div>
  </div>;
}

function Home({ start, startLabel }) {
  const demo = useRef(null);
  return <>
    <section className="press-hero">
      <div className="hero-copy"><h1><span>Your books,</span> <span>ready for</span> <em>review.</em></h1>
        <p>Connect a bank or upload a CSV. Review suggested categories and keep track of what you approve.</p>
        <div className="press-actions"><Link className="press-button" to={start}>{startLabel}<ArrowRight size={17} /></Link>
          <button className="text-action" onClick={() => { demo.current?.scrollIntoView({block: 'center'}); demo.current?.focus({preventScroll: true}); }}>Try the review demo</button></div>
      </div>
      <div className="hero-photo"><img src={ledgerPhoto} alt="A clothbound Rasin ledger resting on ruled accounting paper" fetchPriority="high" width="1536" height="1024" /><ReviewDemo buttonRef={demo} /></div>
    </section>
    <section id="product" className="press-process"><h2>From bank feed to reviewed books</h2>
      <div className="process-columns">{[
        ['Import transactions', 'Link a bank account or bring in a CSV file. Each new transaction enters your review queue.'],
        ['Review a suggestion', 'See the suggested category, confidence, and reason alongside the original transaction.'],
        ['Approve the category', 'Keep the suggestion or choose a different category. Your decision becomes part of your transaction history.']
      ].map(([title, description]) => <article key={title}><ArrowDownRight size={21}/><h3>{title}</h3><p>{description}</p></article>)}</div>
    </section>
    <section id="pricing" className="press-pricing"><div><h2>The Rasin plan</h2><p>Bank connections, CSV imports, and transaction review for your business.</p></div><div><strong>$19.99</strong><span> USD / month</span></div><Link className="press-button" to={start}>{startLabel}<ArrowRight size={16}/></Link></section>
  </>;
}

export default function PublicSite() {
  const { pathname, hash } = useLocation();
  const { auth } = useAuth();
  const menu = useRef(null);
  const start = auth ? '/workspace' : '/app/sign-up';
  const startLabel = auth ? 'Open workspace' : 'Get started';
  useEffect(() => {
    if (menu.current) menu.current.open = false;
    if (hash) document.getElementById(hash.slice(1))?.scrollIntoView();
    else window.scrollTo(0, 0);
  }, [pathname, hash]);
  const navLinks = <><Link to="/#product">Product</Link><Link to="/#pricing">Pricing</Link><Link to="/contact">Contact</Link></>;
  return <div className="press"><a className="customer-skip" href="#public-content">Skip to content</a>
    <header className="press-nav"><Brand /><nav className="press-links" aria-label="Main navigation">{navLinks}</nav>
      <div className="press-nav-actions">{!auth && <Link to="/login">Sign in</Link>}<Link className="press-button" to={start}>{startLabel}</Link></div>
      <details className="press-menu" ref={menu} onKeyDown={e => { if(e.key === 'Escape') { menu.current.open = false; menu.current.querySelector('summary').focus(); } }}><summary aria-label="Navigation"><Menu size={22}/></summary><nav aria-label="Mobile navigation" onClick={() => { menu.current.open = false; }}>{navLinks}</nav></details>
    </header>
    <main id="public-content">{pathname === '/' ? <Home start={start} startLabel={startLabel} /> : pathname === '/about' ? <AboutPage /> : pathname === '/contact' ? <ContactPage /> : <LegalPage page={pathname.slice(1)} />}</main>
    <footer className="press-footer"><Brand/><nav aria-label="Footer navigation"><Link to="/about">About</Link><Link to="/contact">Contact</Link><Link to="/legal">Legal</Link><Link to="/privacy">Privacy</Link><Link to="/terms">Terms</Link></nav><Appearance /></footer>
  </div>;
}
