(() => {
  'use strict';

  const filterForm = document.querySelector('[data-booking-filter]');
  if (!filterForm) return;

  const service = filterForm.querySelector('#servicio');
  const barber = filterForm.querySelector('#barbero');
  const fallbackDate = filterForm.querySelector('#fecha');
  const fallback = filterForm.querySelector('[data-booking-fallback]');
  const calendar = filterForm.querySelector('[data-booking-calendar]');
  const monthTitle = calendar.querySelector('[data-booking-month]');
  const status = calendar.querySelector('[data-booking-status]');
  const daysGrid = calendar.querySelector('[data-booking-days]');
  const previous = calendar.querySelector('[data-booking-prev]');
  const next = calendar.querySelector('[data-booking-next]');
  const bookingForm = document.querySelector('[data-booking-form]');
  const serviceInput = bookingForm.querySelector('[data-booking-service]');
  const barberInput = bookingForm.querySelector('[data-booking-barber]');
  const dateInput = bookingForm.querySelector('[data-booking-date]');
  const timeSelect = bookingForm.querySelector('[data-booking-time]');
  const submitButton = bookingForm.querySelector('[data-booking-submit]');
  const serverEmpty = document.querySelector('[data-booking-server-empty]');
  const monthFormat = new Intl.DateTimeFormat('es-MX', { month: 'long', year: 'numeric', timeZone: 'UTC' });
  const dateFormat = new Intl.DateTimeFormat('es-MX', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });
  const stateLabels = {
    disponible: 'Hay horarios disponibles',
    sin_cupo: 'Sin cupo: agenda llena o fecha bloqueada',
    sin_atencion: 'No hay atención programada',
    sin_servicios: 'No hay servicios activos para reservar',
  };
  let agenda = null;
  let monthVisible = null;
  let selectedDay = '';
  let summaryRequest = 0;
  let slotsRequest = 0;

  function dateFromKey(key) {
    const [year, month, day] = key.split('-').map(Number);
    return new Date(Date.UTC(year, month - 1, day));
  }

  function dateKey(date) {
    return date.toISOString().slice(0, 10);
  }

  function monthIndex(date) {
    return date.getUTCFullYear() * 12 + date.getUTCMonth();
  }

  function selectedIds() {
    return { servicio: service.value, barbero: barber.value };
  }

  function resetTimes() {
    slotsRequest += 1;
    selectedDay = '';
    dateInput.value = '';
    timeSelect.replaceChildren(new Option('Selecciona un horario', ''));
    serviceInput.value = service.value;
    barberInput.value = barber.value;
    dateInput.value = '';
    submitButton.disabled = true;
    bookingForm.hidden = true;
    serverEmpty.hidden = true;
  }

  function renderMonth() {
    if (!agenda || !monthVisible) return;
    const firstMonth = dateFromKey(agenda.desde);
    const lastMonth = dateFromKey(agenda.hasta);
    const year = monthVisible.getUTCFullYear();
    const month = monthVisible.getUTCMonth();
    const firstDay = new Date(Date.UTC(year, month, 1));
    const offset = (firstDay.getUTCDay() + 6) % 7;
    const numberOfDays = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();

    monthTitle.textContent = monthFormat.format(firstDay);
    previous.disabled = monthIndex(monthVisible) <= monthIndex(firstMonth);
    next.disabled = monthIndex(monthVisible) >= monthIndex(lastMonth);
    daysGrid.replaceChildren();

    for (let i = 0; i < offset; i += 1) {
      const empty = document.createElement('span');
      empty.className = 'booking-day booking-day--empty';
      empty.setAttribute('aria-hidden', 'true');
      daysGrid.append(empty);
    }

    for (let day = 1; day <= numberOfDays; day += 1) {
      const date = new Date(Date.UTC(year, month, day));
      const key = dateKey(date);
      const outside = key < agenda.desde || key > agenda.hasta;
      const state = outside ? (key < agenda.desde ? 'pasado' : 'fuera') : (agenda.dias[key] || 'sin_atencion');
      const button = document.createElement('button');
      button.type = 'button';
      button.className = `booking-day booking-day--${state}`;
      button.dataset.date = key;
      button.disabled = state !== 'disponible';
      button.setAttribute('aria-label', `${dateFormat.format(date)}: ${stateLabels[state] || (state === 'pasado' ? 'Fecha pasada' : 'Fuera de los próximos 30 días')}`);
      button.setAttribute('aria-pressed', String(key === selectedDay));
      const number = document.createElement('span');
      number.className = 'booking-day__number';
      number.textContent = String(day);
      const dot = document.createElement('span');
      dot.className = 'booking-day__dot';
      dot.setAttribute('aria-hidden', 'true');
      button.append(number, dot);
      if (state === 'disponible') button.addEventListener('click', () => chooseDay(key));
      daysGrid.append(button);
    }
  }

  async function loadSlots(key) {
    const request = ++slotsRequest;
    const params = new URLSearchParams({ ...selectedIds(), fecha: key });
    const response = await fetch(`disponibilidad-cliente.php?${params}`, {
      headers: { Accept: 'application/json' },
      cache: 'no-store',
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'No se pudieron consultar los horarios.');
    if (request !== slotsRequest) return;
    return data.horarios;
  }

  async function chooseDay(key) {
    selectedDay = key;
    fallbackDate.value = key;
    dateInput.value = key;
    serviceInput.value = service.value;
    barberInput.value = barber.value;
    bookingForm.hidden = true;
    submitButton.disabled = true;
    serverEmpty.hidden = true;
    status.textContent = `Buscando horarios para el ${dateFormat.format(dateFromKey(key))}…`;
    renderMonth();

    try {
      const slots = await loadSlots(key);
      if (!slots || selectedDay !== key) return;
      timeSelect.replaceChildren(new Option('Selecciona un horario', ''));
      slots.forEach((slot) => timeSelect.add(new Option(slot, slot)));
      if (slots.length === 0) {
        agenda.dias[key] = 'sin_cupo';
        selectedDay = '';
        renderMonth();
        status.textContent = 'La disponibilidad cambió y ya no quedan horarios para ese día. Elige otra fecha.';
        return;
      }
      bookingForm.hidden = false;
      status.textContent = `${slots.length} ${slots.length === 1 ? 'horario disponible' : 'horarios disponibles'} el ${dateFormat.format(dateFromKey(key))}. Ahora elige una hora.`;
    } catch {
      status.textContent = 'No se pudieron consultar los horarios. Inténtalo de nuevo.';
    }
  }

  async function loadSummary() {
    const request = ++summaryRequest;
    slotsRequest += 1;
    agenda = null;
    resetTimes();
    const { servicio, barbero: barberId } = selectedIds();
    if (!servicio || !barberId) {
      status.textContent = 'Primero elige un servicio y un barbero para consultar los días disponibles.';
      daysGrid.replaceChildren();
      monthTitle.textContent = 'Disponibilidad';
      calendar.setAttribute('aria-busy', 'false');
      fallback.hidden = false;
      return;
    }

    calendar.setAttribute('aria-busy', 'true');
    status.textContent = 'Consultando disponibilidad para tu selección…';
    daysGrid.replaceChildren();
    const params = new URLSearchParams({ servicio, barbero: barberId });
    try {
      const response = await fetch(`disponibilidad-cliente.php?${params}`, {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || 'No se pudo consultar la agenda.');
      if (request !== summaryRequest) return;
      if (!data || typeof data.desde !== 'string' || typeof data.hasta !== 'string' || !data.dias) {
        throw new Error('La agenda recibida no tiene un formato válido.');
      }
      agenda = data;
      const [year, month] = data.desde.split('-').map(Number);
      monthVisible = new Date(Date.UTC(year, month - 1, 1));
      calendar.setAttribute('aria-busy', 'false');
      fallback.hidden = true;
      renderMonth();

      const values = Object.values(agenda.dias);
      if (values.length && values.every((value) => value === 'sin_atencion')) {
        status.textContent = 'Este barbero aún no tiene horarios configurados. Elige otro barbero o consulta más tarde.';
      } else {
        status.textContent = 'Selecciona un día marcado como disponible para consultar sus horas.';
      }

      if (fallbackDate.value && agenda.dias[fallbackDate.value] === 'disponible') {
        await chooseDay(fallbackDate.value);
      }
    } catch {
      if (request !== summaryRequest) return;
      calendar.setAttribute('aria-busy', 'false');
      fallback.hidden = false;
      monthTitle.textContent = 'Agenda no disponible';
      status.textContent = 'No se pudo consultar la agenda. Usa la selección manual o inténtalo más tarde.';
      daysGrid.replaceChildren();
    }
  }

  calendar.hidden = false;
  serverEmpty.hidden = true;
  bookingForm.hidden = true;
  timeSelect.addEventListener('change', () => {
    submitButton.disabled = timeSelect.value === '';
  });
  service.addEventListener('change', () => { fallbackDate.value = ''; loadSummary(); });
  barber.addEventListener('change', () => { fallbackDate.value = ''; loadSummary(); });
  previous.addEventListener('click', () => {
    if (!agenda) return;
    monthVisible = new Date(Date.UTC(monthVisible.getUTCFullYear(), monthVisible.getUTCMonth() - 1, 1));
    renderMonth();
  });
  next.addEventListener('click', () => {
    if (!agenda) return;
    monthVisible = new Date(Date.UTC(monthVisible.getUTCFullYear(), monthVisible.getUTCMonth() + 1, 1));
    renderMonth();
  });

  loadSummary();
})();
