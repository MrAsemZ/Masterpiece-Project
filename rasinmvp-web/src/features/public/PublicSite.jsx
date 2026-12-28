import LedgerMark from '../../components/ui/LedgerMark';
import { useEffect, useRef } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { Menu } from 'lucide-react';
import Landing from './Landing';
import { useAuth } from '../auth/useAuth';
import Appearance from '../theme/Appearance';
import { ContactPage, LegalPage, AboutPage } from './PublicPages';
import './public.css';

export function Brand() {
  return <Link className="public-brand" to="/"><LedgerMark size={32}/>Rasin</Link>;
}

export default function PublicSite() {
  const { pathname, hash, key } = useLocation();
  const { auth } = useAuth();
  const menu = useRef(null);
  const start = auth ? '/workspace' : '/app/sign-up';
  const startLabel = auth ? 'Open workspace' : 'Get started';
  useEffect(() => {
    if (menu.current) menu.current.open = false;
    if (hash) {
      const section = document.getElementById(hash.slice(1));
      section?.focus({ preventScroll: true });
      section?.scrollIntoView({ behavior: 'instant' });
    } else window.scrollTo(0, 0);
  }, [pathname, hash, key]);
  const navLinks = (
    <>
      <Link to="/#product">Product</Link>
      <Link to="/#how-it-works">How it works</Link>
      <Link to="/#why-rasin">Why Rasin</Link>
      <Link to="/#pricing">Pricing</Link>
      <Link to="/#faq">FAQ</Link>
    </>
  );
  return <div className="press"><a className="customer-skip" href="#public-content">Skip to content</a>
    <header className="press-nav"><Brand /><nav className="press-links" aria-label="Main navigation">{navLinks}</nav>
      <div className="press-nav-actions"><Appearance iconOnly/>{!auth && <Link className="press-sign-in" to="/login">Sign in</Link>}<Link className="press-button" to={start}>{startLabel}</Link></div>
      <details className="press-menu" ref={menu} onKeyDown={event => {
        if (event.key === 'Escape' && menu.current.open) {
          event.preventDefault();
          menu.current.open = false;
          menu.current.querySelector('summary').focus();
        }
      }}>
        <summary aria-label="Navigation"><Menu size={22} aria-hidden="true" /></summary>
        <nav aria-label="Mobile navigation">{navLinks}{!auth && <Link to="/login">Sign in</Link>}</nav>
      </details>
    </header>
    <main id="public-content" tabIndex={-1}>{pathname === '/' ? <Landing start={start} startLabel={startLabel} /> : pathname === '/about' ? <AboutPage /> : pathname === '/contact' ? <ContactPage /> : <LegalPage page={pathname.slice(1)} />}</main>
    <footer className="press-footer"><Brand/><nav aria-label="Footer navigation"><Link to="/about">About</Link><Link to="/contact">Contact</Link><Link to="/legal">Legal</Link><Link to="/privacy">Privacy</Link><Link to="/terms">Terms</Link></nav><a href="#public-content">Back to top ↑</a></footer>
  </div>;
}
