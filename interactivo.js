const formulario = document.querySelector("#formulario-registro");

if (formulario) {
  const correo = formulario.querySelector("#correo");
  const password = formulario.querySelector("#password");
  const confirmacion = formulario.querySelector("#password_confirmacion");
  const terminos = formulario.querySelector("#terminos");
  const fechaNacimiento = formulario.querySelector("#fecha_nacimiento");

  if (fechaNacimiento) {
    const limite = new Date();
    limite.setFullYear(limite.getFullYear() - 18);
    fechaNacimiento.max = [
      limite.getFullYear(),
      String(limite.getMonth() + 1).padStart(2, "0"),
      String(limite.getDate()).padStart(2, "0"),
    ].join("-");
  }
  const listaReglas = formulario.querySelector("#password-rules");
  const mensajeTerminos = formulario.querySelector("#terminos-error");
  const reglasPassword = [
    { id: "longitud", texto: "Al menos 8 caracteres", cumple: (valor) => valor.length >= 8 },
    { id: "mayuscula", texto: "Una letra mayúscula", cumple: (valor) => /[A-Z]/.test(valor) },
    { id: "minuscula", texto: "Una letra minúscula", cumple: (valor) => /[a-z]/.test(valor) },
    { id: "numero", texto: "Un número", cumple: (valor) => /[0-9]/.test(valor) },
    { id: "simbolo", texto: "Un símbolo (por ejemplo: !, @ o #)", cumple: (valor) => /[^A-Za-z0-9]/.test(valor) },
  ];
  const camposTocados = new WeakSet();
  let terminosTocados = false;

  reglasPassword.forEach((regla) => {
    const item = document.createElement("li");
    item.dataset.regla = regla.id;
    item.textContent = regla.texto;
    listaReglas.append(item);
  });

  function actualizarReglasPassword(valor) {
    let cumpleTodas = true;

    reglasPassword.forEach((regla) => {
      const item = listaReglas.querySelector(`[data-regla="${regla.id}"]`);
      const cumple = regla.cumple(valor);
      item.classList.toggle("regla-cumplida", cumple);
      item.setAttribute("aria-label", `${regla.texto}: ${cumple ? "cumplida" : "pendiente"}`);
      cumpleTodas &&= cumple;
    });

    return cumpleTodas;
  }

  function actualizarEstadoCampo(campo, valido, mensaje, mostrar) {
    const contenedor = campo.closest(".campo");
    const salida = formulario.querySelector(`#${campo.id}-error`) ||
      formulario.querySelector(`#confirmacion-error`);

    contenedor.classList.toggle("campo--invalido", mostrar && !valido);
    contenedor.classList.toggle("campo--valido", mostrar && valido);
    campo.setAttribute("aria-invalid", String(mostrar && !valido));
    salida.textContent = mostrar && !valido ? mensaje : "";
  }

  function validarCorreo(mostrar = camposTocados.has(correo)) {
    const valor = correo.value.trim();
    let valido = valor.length > 0 && correo.validity.valid;
    let mensaje = "";

    if (!valor) {
      mensaje = "Ingresa tu correo electrónico.";
    } else if (correo.validity.typeMismatch || !correo.validity.valid) {
      mensaje = "Escribe un correo con formato válido, por ejemplo nombre@dominio.com.";
    }

    actualizarEstadoCampo(correo, valido, mensaje, mostrar);
    return valido;
  }

  function validarPassword(mostrar = camposTocados.has(password)) {
    const valido = actualizarReglasPassword(password.value);
    const mensaje = password.value
      ? "La contraseña todavía no cumple todas las reglas."
      : "Ingresa una contraseña.";

    actualizarEstadoCampo(password, valido, mensaje, mostrar);
    return valido;
  }

  function validarConfirmacion(mostrar = camposTocados.has(confirmacion)) {
    const valido = confirmacion.value.length > 0 && confirmacion.value === password.value;
    let mensaje = "";

    if (!confirmacion.value) {
      mensaje = "Confirma tu contraseña.";
    } else if (!valido) {
      mensaje = "Las contraseñas no coinciden.";
    }

    actualizarEstadoCampo(confirmacion, valido, mensaje, mostrar);
    return valido;
  }

  function validarTerminos(mostrar = terminosTocados) {
    const valido = terminos.checked;
    terminos.setAttribute("aria-invalid", String(mostrar && !valido));
    mensajeTerminos.textContent = mostrar && !valido
      ? "Acepta los términos y condiciones para continuar."
      : "";
    return valido;
  }

  function validarCampo(campo) {
    camposTocados.add(campo);

    if (campo === correo) {
      validarCorreo(true);
    } else if (campo === password) {
      validarPassword(true);
      if (camposTocados.has(confirmacion)) validarConfirmacion(true);
    } else if (campo === confirmacion) {
      validarConfirmacion(true);
    }
  }

  formulario.addEventListener("input", (evento) => {
    if ([correo, password, confirmacion].includes(evento.target)) {
      validarCampo(evento.target);
    }
  });

  formulario.addEventListener("keyup", (evento) => {
    if ([correo, password, confirmacion].includes(evento.target)) {
      validarCampo(evento.target);
    }
  });

  formulario.addEventListener("change", (evento) => {
    if (evento.target === terminos) {
      terminosTocados = true;
      validarTerminos(true);
    } else if ([correo, password, confirmacion].includes(evento.target)) {
      validarCampo(evento.target);
    }
  });

  formulario.addEventListener("click", (evento) => {
    const botonPassword = evento.target.closest("[data-toggle-password]");
    if (botonPassword) {
      const campo = formulario.querySelector(`#${botonPassword.dataset.togglePassword}`);
      const mostrar = campo.type === "password";
      campo.type = mostrar ? "text" : "password";
      botonPassword.setAttribute("aria-pressed", String(mostrar));
      botonPassword.textContent = mostrar ? "Ocultar contraseña" : "Mostrar contraseña";
      return;
    }

    if (evento.target.closest("#alternar-ayuda-password")) {
      const boton = formulario.querySelector("#alternar-ayuda-password");
      const guia = formulario.querySelector("#password-guidance");
      const expandida = boton.getAttribute("aria-expanded") === "true";
      guia.hidden = expandida;
      boton.setAttribute("aria-expanded", String(!expandida));
      boton.textContent = expandida ? "Mostrar reglas de seguridad" : "Ocultar reglas de seguridad";
    }
  });

  formulario.addEventListener("submit", (evento) => {
    camposTocados.add(correo);
    camposTocados.add(password);
    camposTocados.add(confirmacion);
    terminosTocados = true;

    const validaciones = [
      validarCorreo(true),
      validarPassword(true),
      validarConfirmacion(true),
      validarTerminos(true),
    ];

    if (validaciones.includes(false)) {
      evento.preventDefault();
      [correo, password, confirmacion, terminos]
        .find((campo) => campo.getAttribute("aria-invalid") === "true")
        ?.focus();
    }
  });
}
