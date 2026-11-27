# Rasin website (front end)

Rasin helps US freelancers, Small Businesses, and Solopreneurs sort bank transactions with AI and estimate their federal tax. **AI suggests. You approve.**

**This is only the front end.** It is plain HTML and CSS with sample data written into the pages, so nothing is saved or calculated yet. **The back end (Laravel and MySQL) comes next.**

## How to view the site

1. Unzip the folder.
2. Double-click **`index.html`**. It opens in your browser.
3. To see the app, click **Log in**, then **Log in** again. Any input works, and it goes to the dashboard.

You need internet for the font and icons (they load from Google Fonts).

## Folder structure

```
rasin-website/
  index.html            the home page (start here)
  README.md             this file
  css/                  all the styling
  assets/               files used by pages
  pages/                every other page, grouped by purpose
    public/             services.html, about.html, privacy.html, terms.html
    auth/               login.html, signup.html, forgot-password.html
    app/                the logged-in app screens
    admin/              the founder admin screens
```

**`css/`**
- `base.css`: colors, fonts and basic text. Change the colors here and the whole site changes.
- `layout.css`: sidebar, page layout, login card.
- `components.css`: buttons, cards, tables, badges, forms.
- `site.css`: the public website only (top bar, hero, footer).

**`assets/`**
- `rasin-template.csv`: the sample bank file offered on the Import page.

**`pages/app/`** (the screens after login)
- `dashboard.html`: your totals and next tax payment (with sample data)
- `dashboard-new.html`: first-run welcome, 3-step checklist, no data
- `import.html`, `import-processing.html`, `import-done.html`: upload a bank CSV
- `review-queue.html`: approve or reject the AI's suggestions (with sample data)
- `review-queue-empty.html`: first-run empty state
- `transactions.html`: all transactions (with sample data)
- `transactions-empty.html`: first-run empty state
- `tax-estimate.html`: your federal tax, step by step (with sample data)
- `tax-estimate-empty.html`: first-run empty state
- `chart-of-accounts.html`: your accounts and balances
- `ai-assistant.html`: ask questions about your numbers (with sample data)
- `ai-assistant-empty.html`: first-run empty state
- `profile.html`, `profile-billing.html`: settings, plan and invoices
- `help.html`: how Rasin works, glossary, support contact

**`pages/admin/`**
- `admin-overview.html`, `admin-users.html`

## What works now, and what does not

- **Works:** all links between pages, the layout on desktop and phone, and the two pop-up forms (Record a payment, Add account).
- **Not yet:** saving anything. Forms, approve and reject buttons, search and filters are for show until the back end exists.
- **To fill in:** on `pages/public/about.html`, your one-line bio and contact email (marked with square brackets). On `pages/public/privacy.html` and `pages/public/terms.html`, replace the bracketed placeholders (dates, emails, [to be decided] items) with final text after legal review.

## What comes next

The back end, built with Laravel and MySQL: the database tables, login, CSV import, AI categorization, the tax calculator, and billing. When that starts, each page here becomes a Laravel view, and the `css/` and `assets/` folders move into Laravel's `public/` folder.
