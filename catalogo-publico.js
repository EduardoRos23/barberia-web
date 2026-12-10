(() => {
  'use strict';

  const serviciosContenedor = document.querySelector('[data-services-grid]');
  const productosContenedor = document.querySelector('[data-products-list]');
  const barberosContenedor = document.querySelector('[data-barbers-grid]');
  const simbolosServicio = ['✳', '〰', '✂', '◒'];
  const formatoPrecio = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
  });

  function crearElemento(etiqueta, clase, texto) {
    const elemento = document.createElement(etiqueta);
    if (clase) elemento.className = clase;
    if (texto !== undefined) elemento.textContent = texto;
    return elemento;
  }

  function mostrarMensaje(contenedor, mensaje, esError = false) {
    contenedor.replaceChildren();
    const texto = crearElemento(
      'p',
      esError ? 'catalog-message catalog-message--error' : 'catalog-message',
      mensaje,
    );
    texto.setAttribute('role', esError ? 'alert' : 'status');
    contenedor.append(texto);
  }

  function renderizarServicios(servicios) {
    serviciosContenedor.replaceChildren();
    if (servicios.length === 0) {
      mostrarMensaje(serviciosContenedor, 'Todavía no hay servicios activos publicados.');
      return;
    }

    servicios.forEach((servicio, indice) => {
      const tarjeta = crearElemento('article', 'service-card');
      tarjeta.append(crearElemento('span', 'service-card__number', String(indice + 1).padStart(2, '0')));

      const simbolo = crearElemento('span', 'service-card__symbol', simbolosServicio[indice % simbolosServicio.length]);
      simbolo.setAttribute('aria-hidden', 'true');
      tarjeta.append(simbolo);

      tarjeta.append(crearElemento('h3', '', servicio.nombre));
      tarjeta.append(crearElemento(
        'p',
        '',
        servicio.descripcion || 'Consulta los detalles de este servicio al agendar.',
      ));

      const detalles = crearElemento('div', 'service-card__meta');
      detalles.append(crearElemento('strong', 'service-card__price', formatoPrecio.format(Number(servicio.precio))));
      detalles.append(crearElemento('span', 'service-card__duration', `${servicio.duracion_minutos} min`));
      tarjeta.append(detalles);

      const consultar = crearElemento('a', '', 'Consultar disponibilidad');
      consultar.href = '#contacto';
      consultar.setAttribute('aria-label', `Consultar disponibilidad para ${servicio.nombre}`);
      const flecha = crearElemento('span', '', ' ↗');
      flecha.setAttribute('aria-hidden', 'true');
      consultar.append(flecha);
      tarjeta.append(consultar);

      serviciosContenedor.append(tarjeta);
    });
  }

  function renderizarProductos(productos) {
    productosContenedor.replaceChildren();
    if (productos.length === 0) {
      mostrarMensaje(productosContenedor, 'Por ahora no hay productos publicados.');
      return;
    }

    productos.forEach((producto) => {
      const fila = crearElemento('article', 'product-row');
      const informacion = crearElemento('div', 'product-row__info');
      informacion.append(crearElemento('h3', '', producto.nombre));
      informacion.append(crearElemento(
        'p',
        '',
        producto.descripcion || 'Pregunta en la barbería por los detalles de este producto.',
      ));

      const datos = crearElemento('div', 'product-row__meta');
      datos.append(crearElemento('strong', 'product-row__price', formatoPrecio.format(Number(producto.precio))));
      const disponibilidad = crearElemento(
        'span',
        'product-row__availability',
        producto.disponible ? 'Disponible' : 'Agotado',
      );
      disponibilidad.dataset.available = producto.disponible ? 'true' : 'false';
      datos.append(disponibilidad);

      fila.append(informacion, datos);
      productosContenedor.append(fila);
    });
  }

  function renderizarBarberos(barberos) {
    if (!barberosContenedor) return;
    barberosContenedor.replaceChildren();
    if (barberos.length === 0) {
      mostrarMensaje(barberosContenedor, 'El equipo se está formando. Pronto habrá barberos disponibles.');
      return;
    }

    barberos.forEach((barbero, indice) => {
      const tarjeta = crearElemento('article', 'barber-card');

      const foto = crearElemento('div', 'barber-card__photo');
      const img = crearElemento('img');
      img.src = `https://images.unsplash.com/photo-1621605815971-fbc98d665033?auto=format&fit=crop&w=900&q=80&sat=-100&sig=${barbero.id}`;
      img.alt = `${barbero.nombre} trabajando`;
      img.loading = 'lazy';
      const numero = crearElemento('span', '', String(indice + 1).padStart(2, '0'));
      foto.append(img, numero);
      tarjeta.append(foto);

      const info = crearElemento('div', 'barber-card__info');
      const inner = crearElemento('div');
      inner.append(crearElemento('h3', '', barbero.nombre));
      inner.append(crearElemento('p', '', 'Barbero'));
      info.append(inner);
      const flecha = crearElemento('span', 'barber-card__arrow', '↗');
      flecha.setAttribute('aria-hidden', 'true');
      info.append(flecha);
      tarjeta.append(info);

      barberosContenedor.append(tarjeta);
    });
  }

  async function cargarCatalogo() {
    try {
      const respuesta = await fetch('catalogo-publico.php', {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
      });
      if (!respuesta.ok) throw new Error('No se pudo consultar el catálogo.');

      const catalogo = await respuesta.json();
      renderizarServicios(Array.isArray(catalogo.servicios) ? catalogo.servicios : []);
      renderizarProductos(Array.isArray(catalogo.productos) ? catalogo.productos : []);
      renderizarBarberos(Array.isArray(catalogo.barberos) ? catalogo.barberos : []);
    } catch (_error) {
      mostrarMensaje(serviciosContenedor, 'No pudimos cargar los servicios. Inténtalo de nuevo más tarde.', true);
      mostrarMensaje(productosContenedor, 'No pudimos cargar los productos. Inténtalo de nuevo más tarde.', true);
      if (barberosContenedor) {
        mostrarMensaje(barberosContenedor, 'No pudimos cargar el equipo. Inténtalo de nuevo más tarde.', true);
      }
    }
  }

  cargarCatalogo();
})();
