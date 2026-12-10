(() => {
  'use strict';

  const calendar = document.querySelector('[data-availability-calendar]');
  if (!calendar) return;

  const daysGrid = calendar.querySelector('[data-calendar-days]');
  const monthTitle = calendar.querySelector('[data-calendar-month]');
  const statusMessage = calendar.querySelector('[data-calendar-status]');
  const note = calendar.querySelector('[data-calendar-note]');
  const previousButton = calendar.querySelector('[data-calendar-prev]');
  const nextButton = calendar.querySelector('[data-calendar-next]');
  const monthFormat = new Intl.DateTimeFormat('es-MX', { month: 'long', year: 'numeric', timeZone: 'UTC' });
  const dateFormat = new Intl.DateTimeFormat('es-MX', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });
  const estados = {
    disponible: 'Hay horarios disponibles',
    sin_cupo: 'Sin cupo: agenda llena o fecha bloqueada',
    sin_atencion: 'No hay atención programada',
    sin_servicios: 'No hay servicios activos para reservar',
  };
  let agenda;
  let mesVisible;

  function crearFecha(clave) {
    const [anio, mes, dia] = clave.split('-').map(Number);
    return new Date(Date.UTC(anio, mes - 1, dia));
  }

  function claveFecha(fecha) {
    return fecha.toISOString().slice(0, 10);
  }

  function indiceMes(fecha) {
    return fecha.getUTCFullYear() * 12 + fecha.getUTCMonth();
  }

  function crearDia(clave, estado) {
    const celda = document.createElement('div');
    celda.className = `availability-day availability-day--${estado}`;
    celda.setAttribute('role', 'img');
    celda.setAttribute('aria-label', `${dateFormat.format(crearFecha(clave))}: ${estados[estado]}`);

    const numero = document.createElement('span');
    numero.className = 'availability-day__number';
    numero.textContent = String(crearFecha(clave).getUTCDate());

    const punto = document.createElement('span');
    punto.className = 'availability-day__dot';
    punto.setAttribute('aria-hidden', 'true');
    celda.append(numero, punto);
    return celda;
  }

  function renderizarMes() {
    const primerMes = crearFecha(agenda.desde);
    const ultimoMes = crearFecha(agenda.hasta);
    const anio = mesVisible.getUTCFullYear();
    const mes = mesVisible.getUTCMonth();
    const primerDia = new Date(Date.UTC(anio, mes, 1));
    const desplazamiento = (primerDia.getUTCDay() + 6) % 7;
    const cantidadDias = new Date(Date.UTC(anio, mes + 1, 0)).getUTCDate();

    monthTitle.textContent = monthFormat.format(primerDia);
    previousButton.disabled = indiceMes(mesVisible) <= indiceMes(primerMes);
    nextButton.disabled = indiceMes(mesVisible) >= indiceMes(ultimoMes);
    daysGrid.replaceChildren();

    for (let i = 0; i < desplazamiento; i += 1) {
      const vacio = document.createElement('span');
      vacio.className = 'availability-day availability-day--empty';
      vacio.setAttribute('aria-hidden', 'true');
      daysGrid.append(vacio);
    }

    for (let numero = 1; numero <= cantidadDias; numero += 1) {
      const fecha = new Date(Date.UTC(anio, mes, numero));
      const clave = claveFecha(fecha);
      const estado = agenda.dias[clave];
      const fueraDeRango = clave < agenda.desde || clave > agenda.hasta;
      const esPasado = clave < agenda.desde;

      if (fueraDeRango) {
        const celda = document.createElement('div');
        celda.className = `availability-day ${esPasado ? 'availability-day--past' : 'availability-day--outside'}`;
        celda.setAttribute('role', 'img');
        celda.setAttribute('aria-label', `${dateFormat.format(fecha)}: ${esPasado ? 'fecha pasada' : 'fuera de los próximos 30 días'}`);
        const valor = document.createElement('span');
        valor.className = 'availability-day__number';
        valor.textContent = String(numero);
        celda.append(valor);
        daysGrid.append(celda);
      } else {
        daysGrid.append(crearDia(clave, estado || 'sin_atencion'));
      }
    }
  }

  previousButton.addEventListener('click', () => {
    mesVisible = new Date(Date.UTC(mesVisible.getUTCFullYear(), mesVisible.getUTCMonth() - 1, 1));
    renderizarMes();
  });
  nextButton.addEventListener('click', () => {
    mesVisible = new Date(Date.UTC(mesVisible.getUTCFullYear(), mesVisible.getUTCMonth() + 1, 1));
    renderizarMes();
  });

  fetch('disponibilidad-publica.php', {
    headers: { Accept: 'application/json' },
    cache: 'no-store',
  })
    .then((respuesta) => {
      if (!respuesta.ok) throw new Error('No se pudo consultar la agenda.');
      return respuesta.json();
    })
    .then((datos) => {
      if (!datos || typeof datos.desde !== 'string' || typeof datos.hasta !== 'string' || !datos.dias) {
        throw new Error('La agenda tiene un formato no válido.');
      }
      agenda = datos;
      const [anioInicial, mesInicial] = datos.desde.split('-').map(Number);
      mesVisible = new Date(Date.UTC(anioInicial, mesInicial - 1, 1));
      renderizarMes();

      const estadosDia = Object.values(agenda.dias);
      if (estadosDia.length && estadosDia.every((estado) => estado === 'sin_servicios')) {
        statusMessage.textContent = 'Aún no hay servicios activos para consultar disponibilidad.';
        note.textContent = 'Cuando se publiquen servicios, aquí aparecerán los días con horarios libres.';
      } else if (estadosDia.length && estadosDia.every((estado) => estado === 'sin_atencion')) {
        statusMessage.textContent = 'Aún no hay horarios configurados para los barberos.';
      } else {
        statusMessage.textContent = 'La vista muestra disponibilidad general; el horario final depende del servicio y barbero que elijas.';
      }
    })
    .catch(() => {
      statusMessage.textContent = 'No pudimos cargar la disponibilidad. Inténtalo de nuevo más tarde.';
      statusMessage.classList.add('calendar-status--error');
      monthTitle.textContent = 'Agenda no disponible';
      daysGrid.replaceChildren();
      previousButton.disabled = true;
      nextButton.disabled = true;
    });
})();
