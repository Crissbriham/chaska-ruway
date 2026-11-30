/* Reseñas del producto, con hilos anidados que se abren por niveles.
   El navegador solo habla con resenas_api.php (PHP valida la sesión y los permisos).
   Necesita en producto.php:  const PRODUCTO_ID = <id del producto>;

   Cada respuesta guarda en responde_a el id del comentario al que contesta
   (null si contesta a la reseña). Con eso el árbol se construye aquí.
   Solo se muestran las respuestas directas; cada comentario con respuestas
   tiene su propio botón "Ver N respuestas". */
const API_RESENAS = 'resenas_api.php';
const NIVEL_MAXIMO_SANGRIA = 6;   // desde este nivel los comentarios dejan de correrse a la derecha

const estado = {
  datos: null,
  abiertos: new Set(),  // claves desplegadas: 'r-<idResena>' para reseñas, 'n-<idRespuesta>' para comentarios
  respondiendo: null,   // { idResena, idRespuesta, username } o null
  borrador: ''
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

/* ---------- Dibujo general ---------- */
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

/* Corazón: ♡ sin voto, ♥ con voto. En tu propio comentario solo se muestra el contador. */
function botonVoto(accion, idResena, idRespuesta, likes, dioLike, permitido, sesion) {
  if (sesion && !permitido) return `<span class="rs-like rs-like--fijo" title="Tu propio comentario">♡ ${likes}</span>`;
  const datos = `data-accion="${accion}" data-resena="${escaparHTML(idResena)}"`
    + (idRespuesta ? ` data-resp="${escaparHTML(idRespuesta)}"` : '');
  return `<button type="button" class="rs-like${dioLike ? ' rs-like--on' : ''}" ${datos}
            aria-pressed="${dioLike}" aria-label="${dioLike ? 'Quitar me gusta' : 'Me gusta'}">${dioLike ? '♥' : '♡'} ${likes}</button>`;
}

function htmlFormRespuesta(idResena, idRespuesta) {
  const r = estado.respondiendo;
  if (!r || r.idResena !== idResena || (r.idRespuesta || null) !== (idRespuesta || null)) return '';
  const para = r.username ? `Responder a ${escaparHTML(r.username)}…` : 'Escribe una respuesta…';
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

/* ---------- Árbol de comentarios ----------
   Cada nodo: { h: respuesta, hijos: [nodos] }.
   Si un comentario fue eliminado pero tenía respuestas, estas se agrupan bajo un nodo
   "fantasma" ({ h: null, id }) que se dibuja como [comentario eliminado]. */
function idPadre(h) {
  const r = h.responde_a;
  if (!r) return null;
  return typeof r === 'object' ? (r.id_respuesta || null) : String(r);
}

function construirArbol(respuestas) {
  // Orden cronológico: los hijos de cada comentario quedan de más antiguo a más nuevo
  const ordenadas = [...respuestas].sort((a, b) => new Date(a.fecha) - new Date(b.fecha));

  const nodos = new Map();
  ordenadas.forEach((h) => nodos.set(h.id_respuesta, { h, hijos: [] }));

  const raiz = [];
  const fantasmas = new Map();

  ordenadas.forEach((h) => {
    const nodo = nodos.get(h.id_respuesta);
    const padre = idPadre(h);

    if (!padre || padre === h.id_respuesta) {
      raiz.push(nodo);                        // responde directamente a la reseña
    } else if (nodos.has(padre)) {
      nodos.get(padre).hijos.push(nodo);      // responde a otro comentario
    } else {
      if (!fantasmas.has(padre)) {            // el comentario al que respondía ya no existe
        const fantasma = { h: null, id: padre, hijos: [] };
        fantasmas.set(padre, fantasma);
        raiz.push(fantasma);
      }
      fantasmas.get(padre).hijos.push(nodo);
    }
  });
  return raiz;
}

/* Botón "Ver N respuestas" / "Ocultar respuestas" (N = respuestas directas) */
function botonVerRespuestas(clave, cantidad, abierto) {
  return `<button type="button" class="rs-enlace rs-ver" data-accion="alternar_hilo" data-clave="${escaparHTML(clave)}"
            aria-expanded="${abierto}">
      ${abierto ? 'Ocultar respuestas' : `Ver ${cantidad} ${cantidad === 1 ? 'respuesta' : 'respuestas'}`}
    </button>`;
}

function htmlNodo(nodo, idResena, sesion, nivel) {
  const idRes = escaparHTML(idResena);
  const clave = nodo.h ? 'n-' + nodo.h.id_respuesta : 'x-' + nodo.id;
  const abierto = estado.abiertos.has(clave);

  let cabeza;
  let cuerpo = '';
  let idAttr = '';
  if (nodo.h) {
    const h = nodo.h;
    const esVendedor = h.rol_usuario === 'Vendedor';
    const idR = escaparHTML(h.id_respuesta);
    idAttr = ` id="resp-${idR}"`;
    cabeza = `
      <strong>${escaparHTML(h.username)}</strong>
      <span class="rs-rol${esVendedor ? ' rs-rol--vendedor' : ''}">${escaparHTML(h.rol_usuario)}</span>
      <span class="rs-fecha">${escaparHTML(tiempoRelativo(h.fecha))}</span>`;
    cuerpo = `
      <p class="rs-texto">${textoHTML(h.comentario)}</p>
      <div class="rs-acciones">
        ${botonVoto('like_respuesta', idResena, h.id_respuesta, h.likes, h.dio_like, h.permisos.dar_like, sesion)}
        <button type="button" class="rs-enlace" data-accion="abrir_respuesta"
                data-resena="${idRes}" data-resp="${idR}" data-usuario="${escaparHTML(h.username)}">Responder</button>
        ${h.permisos.eliminar
          ? `<button type="button" class="rs-enlace rs-enlace--peligro" data-accion="eliminar_respuesta"
                     data-resena="${idRes}" data-resp="${idR}">Eliminar</button>` : ''}
      </div>
      ${htmlFormRespuesta(idResena, h.id_respuesta)}`;
  } else {
    cabeza = `<em class="rd-eliminado">[comentario eliminado]</em>`;
  }

  // Sus respuestas directas: ocultas hasta que se pulse "Ver N respuestas"
  let hijos = '';
  if (nodo.hijos.length) {
    const plano = nivel >= NIVEL_MAXIMO_SANGRIA ? ' rd-hijos--plano' : '';
    hijos = botonVerRespuestas(clave, nodo.hijos.length, abierto)
      + (abierto
        ? `<div class="rd-hijos${plano}">${nodo.hijos.map((x) => htmlNodo(x, idResena, sesion, nivel + 1)).join('')}</div>`
        : '');
  }

  return `
    <div class="rd-nodo"${idAttr}>
      <div class="rd-cabeza">${cabeza}</div>
      <div class="rd-cuerpo">${cuerpo}${hijos}</div>
    </div>`;
}

function htmlResena(r, sesion) {
  const id = escaparHTML(r.id);
  const clave = 'r-' + r.id;
  const abierto = estado.abiertos.has(clave);

  let hilo = '';
  if (r.total_respuestas > 0) {
    const arbol = construirArbol(r.respuestas);
    hilo = botonVerRespuestas(clave, arbol.length, abierto)
      + (abierto
        ? `<div class="rd-hilo">${arbol.map((nodo) => htmlNodo(nodo, r.id, sesion, 0)).join('')}</div>`
        : '');
  }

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
        ${botonVoto('like_resena', r.id, null, r.likes, r.dio_like, r.permisos.dar_like, sesion)}
        <button type="button" class="rs-enlace" data-accion="abrir_respuesta" data-resena="${id}">Responder</button>
        ${r.permisos.eliminar
          ? `<button type="button" class="rs-enlace rs-enlace--peligro" data-accion="eliminar_resena" data-resena="${id}">Eliminar</button>` : ''}
      </div>
      ${htmlFormRespuesta(r.id, null)}
      ${hilo}
    </article>`;
}

/* Abre solo el camino hasta un comentario: la reseña, el comentario y todos sus ancestros.
   Así, al responder, ves tu respuesta debajo del comentario que contestaste sin desplegar lo demás. */
function abrirCamino(idResena, idRespuesta) {
  estado.abiertos.add('r-' + idResena);
  if (!idRespuesta) return;
  const resena = estado.datos.resenas.find((r) => String(r.id) === String(idResena));
  if (!resena) return;
  const porIdResp = new Map(resena.respuestas.map((h) => [h.id_respuesta, h]));
  let actual = idRespuesta;
  let guardia = 0;
  while (actual && guardia++ < 100) {
    estado.abiertos.add('n-' + actual);
    const h = porIdResp.get(actual);
    actual = h ? idPadre(h) : null;
  }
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
      case 'alternar_hilo': {
        const clave = boton.dataset.clave;
        if (estado.abiertos.has(clave)) estado.abiertos.delete(clave);
        else estado.abiertos.add(clave);
        dibujar();
        break;
      }

      case 'abrir_respuesta':
        if (!estado.datos.sesion) { window.location.href = 'login.php'; return; }
        estado.respondiendo = { idResena, idRespuesta: idRespuesta || null, username: boton.dataset.usuario || null };
        estado.borrador = '';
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
        abrirCamino(destino.idResena, destino.idRespuesta);   // solo el camino hasta tu respuesta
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
        if (!confirm('¿Eliminar este comentario? Sus respuestas se conservarán.')) return;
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
    lista.addEventListener('input', (ev) => {
      if (ev.target.id === 'rs-texto') estado.borrador = ev.target.value;
    });
  }
  cargarResenas();
});