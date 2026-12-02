/* Pantallas de pago de pagar.php: tarjeta, Yape/Plin (QR), transferencia y efectivo.
   El número de tarjeta acepta cualquier combinación de 16 dígitos (es una demostración).
   El número completo y el CVV NUNCA se envían: solo viajan los últimos 4 dígitos. */
(function () {
  const form = document.querySelector('form[action="pagar.php"]');
  if (!form) return;

  const $ = (id) => document.getElementById(id);
  const radios = [...form.querySelectorAll('input[name="id_metodo"]')];
  const paneles = [...form.querySelectorAll('.pago-panel')];
  const errorBox = $('pago-error');
  const boton = $('boton-pagar');
  const soles = (n) => 'S/ ' + Number(n).toFixed(2);

  /* ---------- Mostrar solo el panel del método elegido ---------- */
  function metodoActual() {
    const r = radios.find((x) => x.checked);
    return r ? { tipo: r.dataset.tipo, nombre: r.closest('label').querySelector('strong').textContent.trim() } : null;
  }

  function mostrarPanel() {
    const m = metodoActual();
    if (!m) return;
    paneles.forEach((p) => {
      const activo = p.dataset.panel === m.tipo;
      p.hidden = !activo;
      // Los campos de paneles ocultos no se envían (dos paneles usan el nombre pago_operacion)
      p.querySelectorAll('input').forEach((i) => { i.disabled = !activo; });
    });
    ocultarError();
    if (m.tipo === 'billetera') iniciarQR(m.nombre);
    else detenerQR();
    if (m.tipo === 'tarjeta') pintarTarjeta();
    if (m.tipo === 'transferencia') $('transferencia-monto').textContent = soles(PAGO_TOTAL);
    boton.textContent = (m.tipo === 'efectivo' ? 'Confirmar pedido por ' : 'Pagar ') + soles(PAGO_TOTAL);
  }
  radios.forEach((r) => r.addEventListener('change', mostrarPanel));

  function mostrarError(texto) { errorBox.textContent = texto; errorBox.hidden = false; errorBox.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
  function ocultarError() { errorBox.hidden = true; }

  /* ---------- Tarjeta ---------- */
  const numero = $('pago-numero');
  const titular = $('pago-titular');
  const vence = $('pago-vence');
  const cvv = $('pago-cvv');

  function marcaDe(digitos) {
    if (/^4/.test(digitos)) return 'Visa';
    if (/^(5[1-5]|2(2[2-9]|[3-6]\d|7[01]|720))/.test(digitos)) return 'Mastercard';
    return null;
  }

  // Marca del método elegido (Tarjeta Visa / Tarjeta Mastercard)
  function marcaDelMetodo() {
    const m = metodoActual();
    return m && m.nombre.includes('Mastercard') ? 'Mastercard' : 'Visa';
  }

  // Si la tarjeta es de la otra marca, se elige solo el método correcto
  function elegirMetodoDeMarca(marca) {
    const destino = radios.find((r) => r.dataset.tipo === 'tarjeta'
      && r.closest('label').querySelector('strong').textContent.includes(marca));
    if (destino && !destino.checked) { destino.checked = true; }
  }

  function pintarTarjeta() {
    const d = numero.value.replace(/\D/g, '').slice(0, 16);
    numero.value = d.replace(/(\d{4})(?=\d)/g, '$1 ');
    const segunNumero = marcaDe(d);
    if (segunNumero) elegirMetodoDeMarca(segunNumero);   // 4... = Visa, 5... = Mastercard
    const marca = segunNumero || marcaDelMetodo();         // cualquier otro número: la marca elegida
    $('vista-marca').textContent = marca;
    $('tarjeta-vista').dataset.marca = marca;
    $('vista-numero').textContent = (d + '•'.repeat(16 - d.length)).replace(/(.{4})(?=.)/g, '$1 ');
  }
  numero.addEventListener('input', pintarTarjeta);
  titular.addEventListener('input', () => { $('vista-titular').textContent = titular.value.toUpperCase() || 'NOMBRE Y APELLIDO'; });
  vence.addEventListener('input', () => {
    let d = vence.value.replace(/\D/g, '').slice(0, 4);
    if (d.length > 2) d = d.slice(0, 2) + '/' + d.slice(2);
    vence.value = d;
    $('vista-vence').textContent = d || 'MM/AA';
  });
  cvv.addEventListener('input', () => { cvv.value = cvv.value.replace(/\D/g, '').slice(0, 3); });

  function validarTarjeta() {
    const d = numero.value.replace(/\D/g, '');
    if (d.length !== 16) return 'El número de tarjeta debe tener 16 dígitos.';
    const marca = marcaDelMetodo();
    if (titular.value.trim().length < 3) return 'Escribe el nombre que aparece en la tarjeta.';
    const m = vence.value.match(/^(0[1-9]|1[0-2])\/(\d{2})$/);
    if (!m) return 'Escribe el vencimiento como MM/AA.';
    const finMes = new Date(2000 + Number(m[2]), Number(m[1]), 0, 23, 59, 59);
    if (finMes < new Date()) return 'La tarjeta está vencida.';
    if (!/^\d{3}$/.test(cvv.value)) return 'El CVV son los 3 números del reverso.';
    $('pago-ultimos').value = d.slice(-4);
    $('pago-marca').value = marca;
    return null;
  }

  /* ---------- Yape / Plin: QR con monto y contador ---------- */
  let reloj = null;
  function iniciarQR(nombreMetodo) {
    const app = /plin/i.test(nombreMetodo) ? 'Plin' : 'Yape';
    $('billetera').dataset.app = app.toLowerCase();
    $('billetera-app').textContent = app;
    $('billetera-monto').textContent = soles(PAGO_TOTAL);
    const codigo = 'CR' + Date.now().toString().slice(-8);
    const qr = qrcode(0, 'M');
    qr.addData(`CHASKA RUWAY|${app.toUpperCase()}|${PAGO_TOTAL.toFixed(2)}|${codigo}`);
    qr.make();
    $('billetera-qr').innerHTML = qr.createSvgTag({ cellSize: 5, margin: 2, scalable: true });
    $('billetera-renovar').hidden = true;
    $('billetera-qr').classList.remove('vencido');

    detenerQR();
    let quedan = 300;
    const pintar = () => {
      const m = Math.floor(quedan / 60);
      const s = String(quedan % 60).padStart(2, '0');
      $('billetera-tiempo').innerHTML = quedan > 0 ? `El código vence en <strong>${m}:${s}</strong>` : 'El código venció.';
    };
    pintar();
    reloj = setInterval(() => {
      quedan--;
      pintar();
      if (quedan <= 0) {
        detenerQR();
        $('billetera-qr').classList.add('vencido');
        $('billetera-renovar').hidden = false;
      }
    }, 1000);
  }
  function detenerQR() { if (reloj) clearInterval(reloj); reloj = null; }
  $('billetera-renovar').addEventListener('click', () => iniciarQR($('billetera-app').textContent));

  function validarOperacion(input, max) {
    input.value = input.value.trim();
    return new RegExp('^\\d{6,' + max + '}$').test(input.value) ? null
      : 'Escribe el número de operación (solo números, de 6 a ' + max + ' dígitos).';
  }

  /* ---------- Envío del formulario ---------- */
  let enviando = false;
  form.addEventListener('submit', (ev) => {
    if (enviando) return;
    const m = metodoActual();
    let error = null;
    if (m.tipo === 'tarjeta') error = validarTarjeta();
    if (m.tipo === 'billetera') error = validarOperacion($('pago-operacion-billetera'), 10);
    if (m.tipo === 'transferencia') error = validarOperacion($('pago-operacion-transferencia'), 12);
    if (m.tipo === 'efectivo') {
      const con = $('pago-efectivo').value.trim();
      if (con !== '' && Number(con) < PAGO_TOTAL) error = 'Para pagar en efectivo indica un monto igual o mayor a ' + soles(PAGO_TOTAL) + '.';
    }
    if (m.tipo === 'billetera' && !error && $('billetera-qr').classList.contains('vencido')) error = 'El código QR venció. Genera uno nuevo y vuelve a pagar.';
    if (error) { ev.preventDefault(); mostrarError(error); return; }

    // Pantalla de "procesando" unos segundos, como en una pasarela real
    ev.preventDefault();
    enviando = true;
    boton.disabled = true;
    $('procesando-texto').textContent = {
      tarjeta: 'Procesando el pago con tu tarjeta...',
      billetera: 'Verificando tu pago con ' + $('billetera-app').textContent + '...',
      transferencia: 'Verificando la transferencia...',
      efectivo: 'Registrando tu pedido...',
    }[m.tipo];
    $('procesando').hidden = false;
    setTimeout(() => form.submit(), m.tipo === 'efectivo' ? 900 : 2200);
  });

  mostrarPanel();
})();