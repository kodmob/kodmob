// Uygulamadaki WebView'de (debug derleme) JS calistirir — Chrome DevTools Protocol.
// On kosul: adb forward tcp:9333 localabstract:webview_devtools_remote_<pid>
//   node test/cdp.mjs "location.href"
//   node test/cdp.mjs "location.href='https://ornek.com/'"
const ifade = process.argv[2] || 'location.href';
const port = process.env.CDP_PORT || 9333;
const hedefler = await (await fetch(`http://127.0.0.1:${port}/json`)).json();
const sayfa = hedefler.find((h) => h.type === 'page');
if (!sayfa) { console.error('sayfa yok'); process.exit(1); }
const ws = new WebSocket(sayfa.webSocketDebuggerUrl);
await new Promise((r) => ws.addEventListener('open', r));
ws.send(JSON.stringify({ id: 1, method: 'Runtime.evaluate', params: { expression: ifade, returnByValue: true, awaitPromise: true, userGesture: true } }));
const yanit = await new Promise((r) => ws.addEventListener('message', (e) => { const m = JSON.parse(e.data); if (m.id === 1) r(m); }));
console.log(JSON.stringify(yanit.result?.result?.value ?? yanit.result?.exceptionDetails?.text ?? yanit));
ws.close();
