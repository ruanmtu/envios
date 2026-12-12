/*
 * Gravador de áudio para a conversa.
 * O WhatsApp aceita áudio em OGG/Opus, MP3, M4A/AAC e AMR. O Chrome só grava em WEBM,
 * então o áudio é convertido aqui mesmo para OGG/Opus (sem perda: só muda o "envelope").
 */
window.Gravador = (function () {
  'use strict';

  function escolherFormato() {
    if (!window.MediaRecorder) return null;
    var op = ['audio/ogg;codecs=opus', 'audio/webm;codecs=opus', 'audio/mp4;codecs=mp4a.40.2', 'audio/mp4', 'audio/webm'];
    for (var i = 0; i < op.length; i++) { try { if (MediaRecorder.isTypeSupported(op[i])) return op[i]; } catch (e) {} }
    return '';
  }

  function suportado() { return !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder); }

  /** Começa a gravar. Devolve { parar(): Promise<File>, cancelar(), segundos() }. */
  function iniciar() {
    var formato = escolherFormato();
    return navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }).then(function (stream) {
      var rec = new MediaRecorder(stream, formato ? { mimeType: formato, audioBitsPerSecond: 32000 } : undefined);
      var partes = [];
      var inicio = Date.now();
      rec.ondataavailable = function (e) { if (e.data && e.data.size) partes.push(e.data); };
      rec.start(250);
      function encerrar() { stream.getTracks().forEach(function (t) { t.stop(); }); }
      return {
        segundos: function () { return Math.floor((Date.now() - inicio) / 1000); },
        cancelar: function () { try { rec.stop(); } catch (e) {} encerrar(); },
        parar: function () {
          return new Promise(function (ok, falha) {
            rec.onstop = function () {
              encerrar();
              var tipo = (rec.mimeType || formato || '').toLowerCase();
              var blob = new Blob(partes, { type: tipo });
              var nome = 'audio-' + new Date().toISOString().slice(0, 19).replace(/[-:T]/g, '');
              if (tipo.indexOf('ogg') !== -1) { ok(new File([blob], nome + '.ogg', { type: 'audio/ogg' })); return; }
              if (tipo.indexOf('mp4') !== -1 || tipo.indexOf('aac') !== -1) { ok(new File([blob], nome + '.m4a', { type: 'audio/mp4' })); return; }
              blob.arrayBuffer().then(function (buf) {
                try { ok(new File([webmParaOgg(new Uint8Array(buf))], nome + '.ogg', { type: 'audio/ogg' })); }
                catch (e) { falha(e); }
              }, falha);
            };
            try { rec.stop(); } catch (e) { falha(e); }
          });
        }
      };
    });
  }

  // ------------------------------------------------------------------ WEBM (Matroska) → OGG/Opus
  var MASTER = { 0x18538067: 1, 0x1654AE6B: 1, 0xAE: 1, 0x1F43B675: 1, 0xA0: 1, 0xE1: 1 };

  function lerVint(b, p, manterMarcador) {
    var primeiro = b[p], len = 1, mascara = 0x80;
    while (len <= 8 && !(primeiro & mascara)) { len++; mascara >>= 1; }
    if (len > 8) throw new Error('EBML inválido');
    var valor = manterMarcador ? primeiro : (primeiro & (mascara - 1));
    var tudoUm = (primeiro & (mascara - 1)) === (mascara - 1);
    for (var i = 1; i < len; i++) { valor = valor * 256 + b[p + i]; if (b[p + i] !== 0xFF) tudoUm = false; }
    return { valor: valor, len: len, desconhecido: !manterMarcador && tudoUm };
  }

  function amostrasOpus(pkt) {
    if (!pkt.length) return 0;
    var toc = pkt[0], cfg = toc >> 3, ms;
    if (cfg < 12) ms = [10, 20, 40, 60][cfg & 3];
    else if (cfg < 16) ms = [10, 20][cfg & 1];
    else ms = [2.5, 5, 10, 20][cfg & 3];
    var c = toc & 3, quadros = c === 0 ? 1 : (c === 3 ? (pkt[1] & 0x3F) : 2);
    return Math.round(quadros * ms * 48);
  }

  function webmParaOgg(b) {
    var p = 0, n = b.length, pacotes = [], head = null, canais = 1;
    while (p < n) {
      var id = lerVint(b, p, true); p += id.len;
      if (p >= n) break;
      var tam = lerVint(b, p, false); p += tam.len;
      if (MASTER[id.valor]) continue; // entra no elemento (funciona mesmo com tamanho "desconhecido")
      var fim = tam.desconhecido ? n : Math.min(n, p + tam.valor);
      if (id.valor === 0x63A2) head = b.slice(p, fim); // CodecPrivate = OpusHead
      else if (id.valor === 0x9F) canais = b[p] || 1;  // Channels
      else if (id.valor === 0xA3 || id.valor === 0xA1) { // SimpleBlock / Block
        var trilha = lerVint(b, p, false);
        var ini = p + trilha.len + 3; // + timecode (2) + flags (1)
        if ((b[p + trilha.len + 2] & 0x06) === 0) pacotes.push(b.slice(ini, fim));
      }
      p = fim;
    }
    if (!pacotes.length) throw new Error('Gravação vazia');
    if (!head || head.length < 19) {
      head = new Uint8Array(19);
      head.set([79, 112, 117, 115, 72, 101, 97, 100, 1, canais, 0x38, 0x01, 0x80, 0xBB, 0, 0, 0, 0, 0]);
    }
    var vendor = 'Disparador WhatsApp';
    var tags = new Uint8Array(8 + 4 + vendor.length + 4);
    tags.set([79, 112, 117, 115, 84, 97, 103, 115], 0);
    new DataView(tags.buffer).setUint32(8, vendor.length, true);
    for (var i = 0; i < vendor.length; i++) tags[12 + i] = vendor.charCodeAt(i);

    var serial = (Math.random() * 0xFFFFFFFF) >>> 0, seq = 0, granulo = 0, paginas = [];
    paginas.push(pagina(head, 0, 0x02, serial, seq++));
    paginas.push(pagina(tags, 0, 0x00, serial, seq++));
    for (var k = 0; k < pacotes.length; k++) {
      granulo += amostrasOpus(pacotes[k]);
      paginas.push(pagina(pacotes[k], granulo, k === pacotes.length - 1 ? 0x04 : 0x00, serial, seq++));
    }
    var total = paginas.reduce(function (s, x) { return s + x.length; }, 0), out = new Uint8Array(total), o = 0;
    paginas.forEach(function (x) { out.set(x, o); o += x.length; });
    return out;
  }

  var TABELA = (function () {
    var t = new Uint32Array(256);
    for (var i = 0; i < 256; i++) { var r = i << 24; for (var j = 0; j < 8; j++) r = (r & 0x80000000) ? ((r << 1) ^ 0x04C11DB7) : (r << 1); t[i] = r >>> 0; }
    return t;
  })();
  function crc(d) { var c = 0; for (var i = 0; i < d.length; i++) c = ((c << 8) ^ TABELA[((c >>> 24) ^ d[i]) & 0xFF]) >>> 0; return c >>> 0; }

  function pagina(dados, granulo, tipo, serial, seq) {
    var seg = [], resto = dados.length;
    while (resto >= 255) { seg.push(255); resto -= 255; }
    seg.push(resto);
    var pg = new Uint8Array(27 + seg.length + dados.length), dv = new DataView(pg.buffer);
    pg.set([79, 103, 103, 83], 0); pg[4] = 0; pg[5] = tipo;
    dv.setUint32(6, granulo % 0x100000000, true); dv.setUint32(10, Math.floor(granulo / 0x100000000), true);
    dv.setUint32(14, serial, true); dv.setUint32(18, seq, true); dv.setUint32(22, 0, true);
    pg[26] = seg.length; pg.set(seg, 27); pg.set(dados, 27 + seg.length);
    dv.setUint32(22, crc(pg), true);
    return pg;
  }

  return { suportado: suportado, iniciar: iniciar, webmParaOgg: webmParaOgg };
})();
