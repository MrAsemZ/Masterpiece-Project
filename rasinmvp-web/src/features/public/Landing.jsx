import { useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, BarChart3, Check, ChevronDown, CirclePlay, FileSpreadsheet, Layers, ListChecks, Lock, Sparkles } from 'lucide-react';
import ledgerPhoto from '../../assets/rasin-ledger.jpg';
import flagWatermark from '../../assets/rasin-flag-watermark.webp';
import dollarWatermark from '../../assets/rasin-dollar-watermark.webp';
import { LandingDemo, TourPreview } from './LandingDemo';
import { sampleCategories } from './landingSample';

const steps = [
  { id: 'import', title: 'Import', icon: FileSpreadsheet, description: 'Connect a bank through Plaid or upload a CSV from your bank or card.' },
  { id: 'review', title: 'Review', icon: ListChecks, description: 'Read the suggested category, its confidence score and the reason behind it. Change the category if the purchase belongs somewhere else.' },
  { id: 'books', title: 'Post to books', icon: Layers, description: 'Supported purchases produce a balanced entry after approval. You can also enable rules to approve eligible purchases you specify.' },
  { id: 'reports', title: 'Explore reports', icon: BarChart3, description: 'Open monthly profit and account activity. The separate 2026 federal preview uses eligible posted activity.' },
];

const questions = [
  ['Will Rasin fit my bookkeeping workflow?', 'Rasin covers transaction imports, categorized purchases, monthly profit and account activity. An accountant can help with requirements beyond those records, such as payroll or filing.'],
  ['Can I bring in past transactions?', 'Yes. Upload a bank or card CSV and map its date, description and amount columns. Imported activity goes through the same review process.'],
  ['Can I export my books?', 'A self-service books export is not available yet. You can view your posted account activity and monthly profit in the workspace.'],
  ['What if a suggested category is wrong?', 'Pick a different category while the purchase is in Review Queue. Possible duplicates and certain bank changes get their own review status.'],
  ['How are the financial figures calculated?', 'The ledger and report code calculates figures from posted transactions. Rasin shows when journal coverage is incomplete and when the tax preview needs more information.'],
  ['Where do I enter my bank login?', 'You authenticate inside Plaid Link. Rasin uses the resulting connection token to sync transactions.'],
  ['Where can I read about financial data access and retention?', 'See the Privacy page for the current draft and Contact for questions about access, data requests and retention.'],
  ['Where do I manage or cancel my subscription?', 'Open Billing from your profile. When a Stripe billing profile is available, Manage billing opens the Stripe portal for subscription changes.'],
  ['Does the tax preview file my taxes?', 'The optional 2026 federal estimate covers a single filer with one qualifying service business. It is for planning. File and pay separately.'],
];

const workflow = [
  { title: 'Transaction lists', detail: 'A tag helps you group and search purchases. Rasin also records approved purchases in the accounts behind your books.' },
  { title: 'Manual bookkeeping', detail: 'Entering the bank side and the expense side by hand is another way to keep a ledger. Rasin builds both sides when a supported purchase is approved.' },
];

export default function Landing({ start, startLabel }) {
  const picker = useRef(null);
  const approvalButton = useRef(null);
  const [category, changeCategory] = useState(sampleCategories[0]);
  const [approved, setApproved] = useState(false);
  const [step, selectStep] = useState(steps[0]);
  const StepIcon = step.icon;

  function toggleApproval() {
    if (approved) changeCategory(sampleCategories[0]);
    setApproved(!approved);
  }

  function tryDemo() {
    const control = picker.current ?? approvalButton.current;
    control?.scrollIntoView({ block: 'center', behavior: 'instant' });
    control?.focus({ preventScroll: true });
  }

  const action = <Link className="press-button" to={start}>{startLabel}<ArrowRight size={17} aria-hidden="true" /></Link>;

  return <div className="currency-landing">
    <section className="press-hero" id="hero" aria-labelledby="landing-title">
      <div className="hero-copy">
        <p className="press-kicker">AI-assisted bookkeeping</p>
        <h1 id="landing-title">Know what went into <em>your books.</em></h1>
        <p>Bring in bank transactions or a CSV. See why Rasin suggests a category, make the call, and follow the purchase into your ledger.</p>
        <div className="press-actions">
          {action}
          <button type="button" className="text-action" onClick={tryDemo}><CirclePlay size={19} aria-hidden="true" /> Try the interactive demo</button>
        </div>
        <ul className="hero-facts" aria-label="Included with Rasin">
          <li><Check size={15} aria-hidden="true" /> Double-entry books</li>
          <li><Check size={15} aria-hidden="true" /> Optional 2026 federal estimate</li>
        </ul>
      </div>
      <div className="hero-ledger">
        <img className="hero-watermark" src={flagWatermark} alt="" aria-hidden="true" decoding="async" width="1200" height="800" />
        <img className="hero-photo" src={ledgerPhoto} alt="A green Rasin ledger resting on ruled paper" fetchPriority="high" width="1536" height="1024" />
      </div>
    </section>

    <LandingDemo category={category} approved={approved} changeCategory={changeCategory} onToggleApproval={toggleApproval} picker={picker} approvalButton={approvalButton} />

    <section className="press-audience landing-section" id="why-rasin" tabIndex={-1} aria-labelledby="audience-title">
      <div>
        <p className="press-kicker">Why Rasin</p>
        <h2 id="audience-title">You already run the business.</h2>
      </div>
      <div className="section-copy">
        <p>The workday can end with one more job waiting for you. Sorting transactions, checking what belongs in the books, and figuring out where the month went.</p>
        <p>Rasin puts that work in one review queue, so freelancers, consultants, independent contractors and small business owners can keep track as they go.</p>
      </div>
    </section>

    <section className="press-process landing-section" id="how-it-works" tabIndex={-1} aria-labelledby="process-title">
      <div>
        <p className="press-kicker">How it works</p>
        <h2 id="process-title">From bank activity to booked expenses.</h2>
      </div>
      <ol className="process-list">
        {steps.map(({ id, title, description, icon: Icon }) => <li key={id}>
          <Icon size={20} aria-hidden="true" />
          <div><h3>{title}</h3><p>{description}</p></div>
        </li>)}
      </ol>
    </section>

    <section className="press-showcase landing-section" id="product" tabIndex={-1} aria-labelledby="product-title">
      <div className="showcase-intro">
        <p className="press-kicker">Inside Rasin</p>
        <h2 id="product-title">Follow a purchase through the workspace.</h2>
        <div className="process-steps" role="group" aria-label="Product tour">
          {steps.map(item => <button key={item.id} type="button" aria-pressed={step.id === item.id} aria-controls="tour-example" onClick={() => selectStep(item)}>
            <item.icon size={19} aria-hidden="true" /> {item.title} <ArrowRight size={17} aria-hidden="true" />
          </button>)}
        </div>
      </div>
      <div className="tour-paper" id="tour-example" aria-labelledby="tour-title">
        <div className="tour-heading">
          <StepIcon size={20} aria-hidden="true" /><h3 id="tour-title" aria-live="polite">{step.title}</h3><span>Sample data</span>
        </div>
        <TourPreview key={step.id} step={step.id} approved={approved} category={category} onTryDemo={tryDemo} />
      </div>
    </section>

    <section className="press-ai-math landing-section" id="ai-math" aria-labelledby="math-title">
      <div>
        <p className="press-kicker">How the numbers work</p>
        <h2 id="math-title">AI suggests. <br />The ledger does the math.</h2>
      </div>
      <div className="math-ledger">
        <div>
          <Sparkles size={21} aria-hidden="true" />
          <h3>AI-assisted review</h3>
          <p>Reads transaction details and can suggest a category, confidence score and reason. You can change the suggestion before approving it.</p>
        </div>
        <div>
          <Layers size={21} aria-hidden="true" />
          <h3>Accounting rules</h3>
          <p>Record balanced debits and credits, total posted activity, and calculate the supported federal estimate. Incomplete books can block a report.</p>
        </div>
      </div>
    </section>

    <section className="press-comparison landing-section" id="comparison" aria-labelledby="comparison-title">
      <div><h2 id="comparison-title">What you get beyond a category.</h2></div>
      <dl className="workflow-list">
        {workflow.map(item => <div key={item.title}><dt>{item.title}</dt><dd>{item.detail}</dd></div>)}
        <div><dt>When a bank changes a transaction</dt><dd>Rasin flags affected activity for review and can block reports until the books are checked.</dd></div>
      </dl>
    </section>

    <section className="press-security landing-section" id="security" aria-labelledby="security-title">
      <div>
        <p className="press-kicker">Bank connections and data</p>
        <h2 id="security-title">Know how your data is used.</h2>
      </div>
      <div className="section-copy">
        <p><Lock size={18} aria-hidden="true" /> Bank sign-in happens in Plaid Link. Rasin uses an encrypted connection token to sync activity. CSV import is available too.</p>
        <p>Your workspace shows the records for your account. For questions about retention or access to a copy of your records, <Link to="/contact">contact Rasin</Link> or read the <Link to="/privacy">privacy draft</Link>.</p>
      </div>
    </section>

    <section className="press-pricing" id="pricing" tabIndex={-1} aria-labelledby="pricing-title">
      <img className="pricing-watermark" src={dollarWatermark} alt="" aria-hidden="true" loading="lazy" decoding="async" width="768" height="512" />
      <div>
        <p className="press-kicker">Pricing</p>
        <h2 id="pricing-title">The Rasin plan</h2>
        <p>Bank and CSV imports, transaction review, double-entry books, monthly reporting and the supported 2026 federal preview.</p>
      </div>
      <div className="price-action">
        <p className="price"><strong>$25</strong><span>USD per month</span></p>
        <p className="price"><strong>$300</strong><span>USD per year</span></p>
        {action}
      </div>
    </section>

    <section className="press-answers landing-section" id="faq" tabIndex={-1} aria-labelledby="faq-title">
      <h2 id="faq-title">Frequently asked questions</h2>
      <div>{questions.map(([question, answer]) => <details key={question}>
        <summary>{question}<ChevronDown size={18} aria-hidden="true" /></summary>
        <p>{answer}</p>
      </details>)}</div>
    </section>

    <section className="press-cta landing-section" aria-labelledby="cta-title">
      <div><h2 id="cta-title">Start with your first transaction.</h2><p>Bring a CSV or connect a bank and see what’s waiting for review.</p></div>
      <div>{action}</div>
    </section>
  </div>;
}
