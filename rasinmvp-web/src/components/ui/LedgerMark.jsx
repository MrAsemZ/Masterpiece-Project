export default function LedgerMark({ size = 30, className }) {
  return <svg width={size} height={size} className={className} viewBox="0 0 32 32" fill="currentColor" aria-hidden="true">
    <path d="M1 5c5.4-.6 10 .3 14 2.6V28c-4.3-2.1-8.5-3-14-2.4zM17 7.6c4-2.3 8.6-3.2 14-2.6v20.6c-5.5-.6-9.7.3-14 2.4zM20 13.4l8-1.7V9.8l-8 1.7zm0 4.5 8-1.7v-1.9l-8 1.7zm0 4.5 5-1.1v-1.9l-5 1.1z" fillRule="evenodd"/>
  </svg>;
}
