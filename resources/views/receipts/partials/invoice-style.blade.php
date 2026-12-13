{{-- Gaya kartu invoice. Dipakai halaman invoice & pratinjau di Tampilan Struk & Invoice. --}}
.invoice {
    --ink: #0c2629; --muted: #5d6b6c; --line: #e3e6df; --soft: #f1f3ec;
    width: 100%; max-width: 560px; margin: 0 auto; background: #fff; color: var(--ink);
    border-radius: 18px; overflow: hidden; border: 1px solid var(--line);
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
    font-size: 13px; line-height: 1.45;
    -webkit-print-color-adjust: exact; print-color-adjust: exact;
}
.invoice .head { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 20px 22px; background: var(--soft); border-bottom: 1px solid var(--line); }
.invoice .brand { display: flex; align-items: center; gap: 12px; min-width: 0; }
.invoice .logo { max-height: 56px; max-width: 150px; object-fit: contain; display: block; }
.invoice .mark { width: 44px; height: 44px; border-radius: 12px; background: var(--ink); color: #cdf065; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 20px; flex-shrink: 0; }
.invoice .shop { font-weight: 800; font-size: 17px; letter-spacing: -.01em; line-height: 1.2; }
.invoice .shop-sub { font-size: 11px; color: var(--muted); margin-top: 2px; }
.invoice .title { font-size: 13px; font-weight: 700; letter-spacing: .28em; flex-shrink: 0; }
.invoice .body { padding: 20px 22px 8px; }
.invoice .parties { display: grid; grid-template-columns: minmax(0, 1fr) minmax(min-content, 1fr); gap: 16px; }
.invoice .nowrap { white-space: nowrap; }
.invoice .label { font-size: 10.5px; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
.invoice .strong { font-weight: 700; font-size: 14px; margin-top: 6px; word-break: break-word; }
.invoice .small { font-size: 11.5px; color: var(--muted); margin-top: 3px; }
.invoice .pill { display: inline-block; margin-top: 18px; padding: 6px 14px; border-radius: 999px; border: 1.5px solid; font-weight: 700; font-size: 12px; letter-spacing: .02em; }
.invoice .pill.green { color: #1f7a4d; border-color: #1f7a4d; background: #fff; }
.invoice .pill.amber { color: #a15c00; border-color: #d98e1f; background: #fff7e8; }
.invoice .pill.red { color: #b4232c; border-color: #d9434c; background: #fff0f1; }
.invoice .meta { margin-top: 12px; display: flex; flex-wrap: wrap; gap: 6px 14px; font-size: 11.5px; color: var(--muted); }
.invoice .meta b { color: var(--ink); font-weight: 600; }
.invoice .void { margin-top: 14px; padding: 10px 12px; border-radius: 10px; background: #fff0f1; color: #b4232c; font-size: 12px; }
.invoice table { width: 100%; border-collapse: collapse; margin-top: 18px; }
.invoice th { background: var(--soft); text-align: right; font-size: 11.5px; font-weight: 700; padding: 10px 8px; border-bottom: 2px solid var(--line); white-space: nowrap; }
.invoice th:first-child, .invoice td:first-child { text-align: left; }
.invoice td { text-align: right; padding: 11px 8px; vertical-align: top; border-bottom: 1px solid var(--line); font-size: 12.5px; white-space: nowrap; }
.invoice td:first-child { white-space: normal; word-break: break-word; }
.invoice td.qty, .invoice th.qty { text-align: center; }
.invoice .note { display: block; font-size: 11px; color: var(--muted); margin-top: 2px; }
.invoice .group td { background: #fafbf8; font-size: 11px; font-weight: 700; color: var(--muted); padding: 6px 8px; }
.invoice .sum { margin: 14px 0 0; padding-left: 36px; }
.invoice .row { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; padding: 7px 0; }
.invoice .row .k { font-size: 11px; letter-spacing: .05em; text-transform: uppercase; color: var(--muted); }
.invoice .row .v { font-weight: 700; font-size: 14px; white-space: nowrap; }
.invoice .row .v.due { color: #a15c00; }
.invoice .total { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 8px 0; padding: 16px 18px; background: var(--ink); color: #fff; }
.invoice .total .k { font-size: 12px; letter-spacing: .06em; text-transform: uppercase; }
.invoice .total .v { font-size: 21px; font-weight: 800; white-space: nowrap; }
.invoice .order-note { margin-top: 16px; padding: 14px 16px; background: var(--soft); }
.invoice .order-note .h { font-weight: 700; font-size: 13.5px; }
.invoice .order-note .t { margin-top: 5px; white-space: pre-line; word-break: break-word; }
.invoice .foot { margin: 18px 22px 0; padding: 16px 0 20px; border-top: 1px solid var(--line); text-align: center; font-size: 12.5px; }
.invoice .foot .msg { white-space: pre-line; }
.invoice .qr { width: 96px; height: 96px; margin: 12px auto 4px; }
.invoice .qr svg { width: 100%; height: 100%; display: block; }
.invoice .made { margin-top: 10px; font-size: 10.5px; color: var(--muted); }
