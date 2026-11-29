/* Reseñas del producto, con hilo de respuestas estilo TikTok.
   El navegador solo habla con resenas_api.php (PHP valida la sesión y los permisos).
   Necesita en producto.php:  const PRODUCTO_ID = <id del producto>; */
const API_RESENAS = 'resenas_api.php';

const estado = {
  datos: null,          // última respuesta de resenas_api.php
  abiertas: new Set(),  // reseñas con el hilo desplegado
  respondiendo: null,   // { idResena, idRespuesta, username } o null
  borrador: ''          // texto que se está escribiendo en la respuesta
};

const porId = (id) => document.getElementById(id);

/* ---------- Utilidades ---------- */
function escaparHTML(t) {
  const mapa = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
  return String(t ?? '').replace(/[&<>"']/g, (c) => mapa[c]);
}

function textoHTML(t) {
  return escaparHTML(t).replace(/\n/g, '<br>');
}

function dibujarEstrellas(puntuacion) {
  const n = Math.max(0, Math.min(5, Math.round(Number(puntuacion) || 0)));
  const estrellas = [1, 2, 3, 4, 5].map((i) => `<span${i <= n ? ' class="on"' : ''}>★</span>`).join('');
  return `<span class="estrellas" role="img" aria-label="${n} de 5 estrellas">${estrellas}</span>`;
}

function tiempoRelativo(iso) {
  if (!iso) return '';
  const fecha = new Date(iso);
  if (isNaN(fecha)) return '';
  const seg = Math.floor((Date.now() - fecha.getTime()) / 1000);
  if (seg < 60) return 'hace un momento';
  const min = Math.floor(seg / 60);
  if (min < 60) return `hace ${min} min`;
  const horas = Math.floor(min / 60);
  if (horas < 24) return `hace ${horas} h`;
  const dias = Math.floor(horas / 24);
  if (dias < 30) return `hace ${dias} ${dias === 1 ? 'día' : 'días'}`;
  return fecha.toLocaleDateString('es-PE');
}

function mostrarMensaje(texto, tipo = 'error') {
  const caja = porId('mensaje-resenas');
  if (!caja) return;
  caja.textContent = texto;
  caja.className = 'aviso' + (tipo === 'error' ? ' aviso--error' : '');
  caja.hidden = !texto;
}

/* ---------- Comunicación con resenas_api.php ---------- */
async function llamar(cuerpo) {
  const res = await fetch(API_RESENAS, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
    body: JSON.stringify({ id_producto: PRODUCTO_ID, ...cuerpo })
  });
  if (res.status === 401) {
    window.location.href = 'login.php';
    throw new Error('Inicia sesión para continuar.');
  }
  const datos = await res.json().catch(() => null);
  if (!res.ok || !datos || !datos.ok) throw new Error((datos && datos.error) || 'Error ' + res.status);
  return datos;
}

async function cargarResenas() {
  try {
    const res = await fetch(`${API_RESENAS}?id_producto=${encodeURIComponent(PRODUCTO_ID)}`, {
      headers: { 'Accept': 'application/json' }
    });
    const datos = await res.json().catch(() => null);
    if (!res.ok || !datos || !datos.ok) throw new Error((datos && datos.error) || 'Error ' + res.status);
    estado.datos = datos;
    mostrarMensaje('');
    dibujar();
  } catch (err) {
    porId('lista-resenas').innerHTML =
      '<p class="aviso aviso--error">No se pudieron cargar las reseñas: ' + escaparHTML(err.message) + '</p>';
  }
}

/* ---------- Dibujo ---------- */
function dibujar() {
  const d = estado.datos;

  porId('resumen-resenas').innerHTML = d.total > 0
    ? `<div class="resumen-nota">${Number(d.promedio).toFixed(1)}</div>
       ${dibujarEstrellas(d.promedio)}
       <span class="nota">${d.total} ${d.total === 1 ? 'reseña' : 'reseñas'}</span>`
    : '<p class="ayuda">Todavía nadie ha reseñado este producto.</p>';

  const motivos = {
    login: '<a href="login.php">Inicia sesión</a> para reseñar productos que hayas comprado.',
    vendedor: 'Estás con una cuenta de vendedor: las reseñas las publican los compradores.',
    sin_compra: 'Podrás dejar una reseña cuando compres este producto.',
    ya_reseno: 'Ya publicaste tu reseña de este producto.'
  };
  porId('form-resena').hidden = !d.puede_resenar;
  const aviso = porId('aviso-resenar');
  aviso.hidden = d.puede_resenar;
  aviso.innerHTML = d.puede_resenar ? '' : (motivos[d.motivo_no_resenar] || '');

  porId('lista-resenas').innerHTML = d.resenas.length
    ? d.resenas.map((r) => htmlResena(r, d.sesion)).join('')
    : '<div class="caja"><p class="ayuda">Todavía no hay reseñas para este producto.</p></div>';
}

function botonLike(accion, idResena, idRespuesta, likes, dioLike, permitido, sesion) {
  // Con sesión iniciada, el propio comentario no se puede likear: se muestra solo el contador
  if (sesion && !permitido) return `<span class="rs-like rs-like--fijo">♡ ${likes}</span>`;
  const datos = `data-accion="${accion}" data-resena="${escaparHTML(idResena)}"`
    + (idRespuesta ? ` data-resp="${escaparHTML(idRespuesta)}"` : '');
  return `<button type="button" class="rs-like${dioLike ? ' rs-like--on' : ''}" ${datos}
            aria-pressed="${dioLike}" aria-label="${dioLike ? 'Quitar like' : 'Dar like'}">${dioLike ? '♥' : '♡'} ${likes}</button>`;
}

function htmlFormRespuesta(idResena, idRespuesta) {
  const r = estado.respondiendo;
  if (!r || r.idResena !== idResena || (r.idRespuesta || null) !== (idRespuesta || null)) return '';
  const para = r.username ? `Respondiendo a @${escaparHTML(r.username)}…` : 'Escribe una respuesta…';
  return `
    <div class="rs-form">
      <label class="sr" for="rs-texto">${para}</label>
      <textarea id="rs-texto" class="rs-input" maxlength="500" rows="2" placeholder="${para}">${escaparHTML(estado.borrador)}</textarea>
      <div class="rs-form__botones">
        <button type="button" class="boton" data-accion="enviar_respuesta">Responder</button>
        <button type="button" class="boton boton--borde" data-accion="cancelar_respuesta">Cancelar</button>
      </div>
    </div>`;
}

function htmlRespuesta(h, idResena, sesion, indice) {
  const esVendedor = h.rol_usuario === 'Vendedor';

  // @usuario: si el comentario respondido sigue existiendo, la mención lleva hasta él
  let mencion = '';
  if (h.responde_a && h.responde_a.username) {
    const nombre = '@' + escaparHTML(h.responde_a.username);
    const original = indice.get(h.responde_a.id_respuesta);
    if (original) {
      const texto = String(original.comentario || '');
      const vista = texto.length > 80 ? texto.slice(0, 80) + '…' : texto;
      mencion = `<button type="button" class="rs-mencion" data-accion="ir_a_respuesta"
                   data-destino="resp-${escaparHTML(original.id_respuesta)}"
                   title="${escaparHTML('Respondiendo a: ' + vista)}">${nombre}</button> `;
    } else {
      mencion = `<span class="rs-mencion">${nombre}</span> `;
    }
  }
  const idR = escaparHTML(h.id_respuesta);
  const idRes = escaparHTML(idResena);
  return `
    <div class="rs-resp" id="resp-${idR}">
      <div class="rs-resp__cabeza">
        <strong>${escaparHTML(h.username)}</strong>
        <span class="rs-rol${esVendedor ? ' rs-rol--vendedor' : ''}">${escaparHTML(h.rol_usuario)}</span>
        <span class="rs-fecha">${escaparHTML(tiempoRelativo(h.fecha))}</span>
      </div>
      <p class="rs-texto">${mencion}${textoHTML(h.comentario)}</p>
      <div class="rs-acciones">
        ${botonLike('like_respuesta', idResena, h.id_respuesta, h.likes, h.dio_like, h.permisos.dar_like, sesion)}
        <button type="button" class="rs-enlace" data-accion="abrir_respuesta"
                data-resena="${idRes}" data-resp="${idR}" data-usuario="${escaparHTML(h.username)}">Responder</button>
        ${h.permisos.eliminar
          ? `<button type="button" class="rs-enlace rs-enlace--peligro" data-accion="eliminar_respuesta"
                     data-resena="${idRes}" data-resp="${idR}">Eliminar</button>` : ''}
      </div>
      ${htmlFormRespuesta(idResena, h.id_respuesta)}
    </div>`;
}

/* Ordena el hilo para que cada respuesta quede justo debajo del comentario al que responde.
   Las respuestas directas a la reseña van en orden cronológico; después de cada comentario
   vienen las respuestas que recibió (también en orden cronológico). */
function ordenarHilo(respuestas) {
  const ids = new Set(respuestas.map((h) => h.id_respuesta));
  const hijos = new Map();   // id del comentario -> respuestas que recibió
  const raiz = [];           // respuestas directas a la reseña

  respuestas.forEach((h) => {
    const padre = h.responde_a && h.responde_a.id_respuesta;
    if (padre && padre !== h.id_respuesta && ids.has(padre)) {
      if (!hijos.has(padre)) hijos.set(padre, []);
      hijos.get(padre).push(h);
    } else {
      raiz.push(h);
    }
  });

  const salida = [];
  const vistos = new Set();
  const agregar = (h) => {
    if (vistos.has(h.id_respuesta)) return;
    vistos.add(h.id_respuesta);
    salida.push(h);
    (hijos.get(h.id_respuesta) || []).forEach(agregar);
  };
  raiz.forEach(agregar);
  respuestas.forEach(agregar);   // por seguridad: nada se queda fuera
  return salida;
}

function htmlResena(r, sesion) {
  const id = escaparHTML(r.id);
  const abierta = estado.abiertas.has(r.id);
  const n = r.total_respuestas;
  const indice = new Map(r.respuestas.map((x) => [x.id_respuesta, x]));

  const hilo = n > 0 ? `
    <button type="button" class="rs-enlace rs-ver" data-accion="alternar_hilo" data-resena="${id}" aria-expanded="${abierta}">
      ${abierta ? 'Ocultar respuestas' : `Ver ${n} ${n === 1 ? 'respuesta' : 'respuestas'}`}
    </button>
    ${abierta ? `<div class="rs-hilo">${ordenarHilo(r.respuestas).map((h) => htmlRespuesta(h, r.id, sesion, indice)).join('')}</div>` : ''}` : '';

  return `
    <article class="resena rs-resena" id="resena-${id}">
      <div class="rs-cabeza">
        ${dibujarEstrellas(r.puntuacion)}
        ${r.etiqueta ? `<span class="rs-etiqueta">✓ ${escaparHTML(r.etiqueta)}</span>` : ''}
      </div>
      ${r.titulo ? `<h3>${escaparHTML(r.titulo)}</h3>` : ''}
      ${r.comentario ? `<p>${textoHTML(r.comentario)}</p>` : ''}
      <span class="resena__autor">Por <strong>${escaparHTML(r.username)}</strong> · ${escaparHTML(tiempoRelativo(r.fecha_publicacion) || 'Reciente')}</span>
      <div class="rs-acciones">
        ${botonLike('like_resena', r.id, null, r.likes, r.dio_like, r.permisos.dar_like, sesion)}
        <button type="button" class="rs-enlace" data-accion="abrir_respuesta" data-resena="${id}">Responder</button>
        ${r.permisos.eliminar
          ? `<button type="button" class="rs-enlace rs-enlace--peligro" data-accion="eliminar_resena" data-resena="${id}">Eliminar</button>` : ''}
      </div>
      ${htmlFormRespuesta(r.id, null)}
      ${hilo}
    </article>`;
}

/* ---------- Acciones ---------- */
async function publicarResena(ev) {
  ev.preventDefault();
  const boton = porId('btn-publicar-resena');
  boton.disabled = true;
  boton.textContent = 'Publicando…';
  try {
    const elegida = document.querySelector('#form-resena input[name="puntuacion"]:checked');
    await llamar({
      accion: 'crear',
      puntuacion: Number(elegida ? elegida.value : 0),
      titulo: porId('titulo').value.trim(),
      comentario: porId('comentario').value.trim()
    });
    porId('form-resena').reset();
    await cargarResenas();
  } catch (err) {
    mostrarMensaje(err.message);
  } finally {
    boton.disabled = false;
    boton.textContent = 'Publicar reseña';
  }
}

async function manejarClic(ev) {
  const boton = ev.target.closest('[data-accion]');
  if (!boton) return;

  const accion = boton.dataset.accion;
  const idResena = boton.dataset.resena || '';
  const idRespuesta = boton.dataset.resp || '';

  try {
    switch (accion) {
      case 'alternar_hilo':
        if (estado.abiertas.has(idResena)) estado.abiertas.delete(idResena);
        else estado.abiertas.add(idResena);
        dibujar();
        break;

      case 'ir_a_respuesta': {
        const destino = document.getElementById(boton.dataset.destino);
        if (destino) {
          destino.scrollIntoView({ behavior: 'smooth', block: 'center' });
          destino.classList.remove('rs-resaltado');
          void destino.offsetWidth;   // reinicia la animación si se hace clic varias veces
          destino.classList.add('rs-resaltado');
        }
        break;
      }

      case 'abrir_respuesta':
        if (!estado.datos.sesion) { window.location.href = 'login.php'; return; }
        estado.respondiendo = { idResena, idRespuesta: idRespuesta || null, username: boton.dataset.usuario || null };
        estado.borrador = '';
        if (idRespuesta) estado.abiertas.add(idResena);
        dibujar();
        { const campo = porId('rs-texto'); if (campo) campo.focus(); }
        break;

      case 'cancelar_respuesta':
        estado.respondiendo = null;
        estado.borrador = '';
        dibujar();
        break;

      case 'enviar_respuesta': {
        const destino = estado.respondiendo;
        const campo = porId('rs-texto');
        const texto = campo ? campo.value.trim() : '';
        if (!destino) return;
        if (!texto) { mostrarMensaje('Escribe una respuesta.'); return; }
        boton.disabled = true;
        try {
          await llamar({
            accion: 'responder',
            id_resena: destino.idResena,
            responde_a: destino.idRespuesta || '',
            comentario: texto
          });
        } finally {
          boton.disabled = false;
        }
        estado.abiertas.add(destino.idResena);
        estado.respondiendo = null;
        estado.borrador = '';
        await cargarResenas();
        break;
      }

      case 'like_resena':
      case 'like_respuesta':
        await llamar({ accion, id_resena: idResena, id_respuesta: idRespuesta });
        await cargarResenas();
        break;

      case 'eliminar_resena':
        if (!confirm('¿Eliminar tu reseña? Se borrarán también sus respuestas.')) return;
        await llamar({ accion, id_resena: idResena });
        await cargarResenas();
        break;

      case 'eliminar_respuesta':
        if (!confirm('¿Eliminar esta respuesta?')) return;
        await llamar({ accion, id_resena: idResena, id_respuesta: idRespuesta });
        await cargarResenas();
        break;
    }
  } catch (err) {
    mostrarMensaje(err.message);
  }
}

document.addEventListener('DOMContentLoaded', () => {
  const form = porId('form-resena');
  if (form) form.addEventListener('submit', publicarResena);

  const lista = porId('lista-resenas');
  if (lista) {
    lista.addEventListener('click', manejarClic);
    // Guarda lo escrito para no perderlo cuando la lista se vuelve a dibujar (por ejemplo, tras un like)
    lista.addEventListener('input', (ev) => {
      if (ev.target.id === 'rs-texto') estado.borrador = ev.target.value;
    });
  }
  cargarResenas();
});