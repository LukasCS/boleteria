// Door scanner. Reads QR codes from the camera and checks each one with the
// server. Uses the browser's BarcodeDetector when it has one, otherwise jsQR.
(() => {
  const root = document.getElementById('door');
  const scanUrl = root.dataset.scanUrl;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;

  const video = document.getElementById('video');
  const canvas = document.getElementById('frame');
  const ctx = canvas.getContext('2d', { willReadFrequently: true });
  const status = document.getElementById('camera-status');
  const startButton = document.getElementById('camera-start');
  const box = document.getElementById('result');
  const title = document.getElementById('result-title');
  const detail = document.getElementById('result-detail');

  const TITLES = {
    admitted: 'Let in',
    already_used: 'Already used',
    wrong_event: 'Wrong event',
    voided: 'Cancelled ticket',
    invalid: 'Not valid',
    error: 'No answer',
  };

  let busy = false;
  let lastPayload = '';
  let lastAt = 0;
  let detector = null;
  let audio = null;

  function beep(ok) {
    try {
      audio = audio || new AudioContext();
      const osc = audio.createOscillator();
      const gain = audio.createGain();
      osc.frequency.value = ok ? 880 : 220;
      gain.gain.value = 0.15;
      osc.connect(gain).connect(audio.destination);
      osc.start();
      osc.stop(audio.currentTime + (ok ? 0.12 : 0.45));
    } catch (_) { /* sound is optional */ }
  }

  function show(result, text) {
    box.className = 'result ' + (result === 'admitted' ? 'ok' : 'bad');
    title.textContent = TITLES[result] || result;
    detail.textContent = text;
  }

  async function check(payload) {
    const now = Date.now();
    // The camera sees the same code many times a second; check it once.
    if (busy || (payload === lastPayload && now - lastAt < 4000)) return;
    busy = true;
    lastPayload = payload;
    lastAt = now;
    try {
      const res = await fetch(scanUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ payload }),
        credentials: 'same-origin',
      });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      const who = data.ticket ? `#${data.ticket.number} ${data.ticket.holder}. ` : '';
      show(data.result, who + data.message);
      beep(data.ok);
      document.getElementById('admitted').textContent = data.admitted;
      document.getElementById('sold').textContent = data.sold;
    } catch (err) {
      show('error', 'Could not reach the server (' + err.message + '). Try again.');
      beep(false);
      lastPayload = '';
    } finally {
      busy = false;
    }
  }

  async function detect() {
    if (video.readyState >= 2) {
      try {
        if (detector) {
          const codes = await detector.detect(video);
          if (codes.length) check(codes[0].rawValue);
        } else if (window.jsQR) {
          canvas.width = video.videoWidth;
          canvas.height = video.videoHeight;
          ctx.drawImage(video, 0, 0);
          const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
          const code = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
          if (code && code.data) check(code.data);
        }
      } catch (_) { /* skip this frame */ }
    }
    setTimeout(() => requestAnimationFrame(detect), 120);
  }

  async function startCamera() {
    startButton.hidden = true;
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      status.textContent = 'This browser cannot use the camera here. The camera needs https or localhost. Use the code box below.';
      return;
    }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
      video.srcObject = stream;
      await video.play();
      if ('BarcodeDetector' in window) {
        const formats = await window.BarcodeDetector.getSupportedFormats();
        if (formats.includes('qr_code')) detector = new window.BarcodeDetector({ formats: ['qr_code'] });
      }
      status.textContent = detector ? 'Camera on (built-in QR reader).' : 'Camera on (jsQR reader).';
      detect();
    } catch (err) {
      status.textContent = 'Camera not available: ' + err.message + '. Use the code box below.';
      startButton.hidden = false;
    }
  }

  startButton.addEventListener('click', startCamera);
  document.getElementById('manual').addEventListener('submit', (e) => {
    e.preventDefault();
    const input = document.getElementById('manual-code');
    const value = input.value.trim();
    if (value) {
      lastPayload = '';
      check(value);
      input.value = '';
    }
  });

  startCamera();
})();
