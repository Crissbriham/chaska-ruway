<?php
/* Paneles de pago de pagar.php: se muestra solo el del método elegido (lo maneja js/pago.js).
   Los campos del número de tarjeta y del CVV NO tienen atributo name: nunca se envían al servidor.
   Solo viajan los últimos 4 dígitos, la marca, el titular y el vencimiento. */
?>
<fieldset class="grupo pago-paneles">
  <legend>Datos del pago</legend>

  <!-- Tarjeta Visa / Mastercard -->
  <div class="pago-panel" data-panel="tarjeta" hidden>
    <div class="tarjeta-vista" id="tarjeta-vista" aria-hidden="true">
      <div class="tarjeta-vista__fila">
        <span class="tarjeta-vista__chip"></span>
        <span class="tarjeta-vista__marca" id="vista-marca">Tarjeta</span>
      </div>
      <div class="tarjeta-vista__numero" id="vista-numero">•••• •••• •••• ••••</div>
      <div class="tarjeta-vista__fila">
        <div><small>Titular</small><span id="vista-titular">NOMBRE Y APELLIDO</span></div>
        <div><small>Vence</small><span id="vista-vence">MM/AA</span></div>
      </div>
    </div>
    <div class="pago-campos">
      <div class="campo completo">
        <label for="pago-numero">Número de tarjeta</label>
        <input type="text" id="pago-numero" inputmode="numeric" autocomplete="cc-number" maxlength="19" placeholder="0000 0000 0000 0000">
      </div>
      <div class="campo completo">
        <label for="pago-titular">Nombre como aparece en la tarjeta</label>
        <input type="text" id="pago-titular" name="pago_titular" autocomplete="cc-name" maxlength="60" placeholder="Lucía Ramos">
      </div>
      <div class="campo">
        <label for="pago-vence">Vencimiento</label>
        <input type="text" id="pago-vence" name="pago_vence" inputmode="numeric" autocomplete="cc-exp" maxlength="5" placeholder="MM/AA">
      </div>
      <div class="campo">
        <label for="pago-cvv">CVV</label>
        <input type="password" id="pago-cvv" inputmode="numeric" autocomplete="cc-csc" maxlength="3" placeholder="123">
      </div>
    </div>
    <input type="hidden" name="pago_ultimos" id="pago-ultimos">
    <input type="hidden" name="pago_marca" id="pago-marca">
  </div>

  <!-- Yape / Plin -->
  <div class="pago-panel" data-panel="billetera" hidden>
    <div class="billetera" id="billetera">
      <div class="billetera__qr" id="billetera-qr" role="img" aria-label="Código QR para pagar"></div>
      <div class="billetera__info">
        <p class="billetera__titulo">Escanea con <strong id="billetera-app">Yape</strong></p>
        <p class="billetera__monto" id="billetera-monto"></p>
        <p class="billetera__dato">A nombre de <strong>Chaska Ruway S.A.C.</strong></p>
        <p class="billetera__dato">o al número <strong>987 654 321</strong></p>
        <p class="billetera__tiempo" id="billetera-tiempo">El código vence en <strong>5:00</strong></p>
        <button type="button" class="enlace-boton" id="billetera-renovar" hidden>Generar un código nuevo</button>
      </div>
    </div>
    <ol class="pago-pasos">
      <li>Abre tu app y escanea el código.</li>
      <li>Confirma el pago por el monto exacto.</li>
      <li>Escribe aquí el número de operación que te muestra la app.</li>
    </ol>
    <div class="campo">
      <label for="pago-operacion-billetera">Número de operación</label>
      <input type="text" id="pago-operacion-billetera" name="pago_operacion" inputmode="numeric" maxlength="10" placeholder="Ej. 12345678">
    </div>
  </div>

  <!-- Transferencia bancaria -->
  <div class="pago-panel" data-panel="transferencia" hidden>
    <dl class="cuenta-banco">
      <dt>Banco</dt><dd>BCP</dd>
      <dt>Titular</dt><dd>Chaska Ruway S.A.C.</dd>
      <dt>Cuenta corriente en soles</dt><dd>191-0000000-0-00</dd>
      <dt>CCI</dt><dd>002-191-000000000000-00</dd>
      <dt>Monto exacto</dt><dd id="transferencia-monto"></dd>
    </dl>
    <div class="campo">
      <label for="pago-operacion-transferencia">Número de operación de la transferencia</label>
      <input type="text" id="pago-operacion-transferencia" name="pago_operacion" inputmode="numeric" maxlength="12" placeholder="Ej. 00123456">
    </div>
  </div>

  <!-- Efectivo contra entrega -->
  <div class="pago-panel" data-panel="efectivo" hidden>
    <p class="pago-texto">Pagas en efectivo cuando recibas tu pedido. El repartidor lleva el comprobante.</p>
    <div class="campo">
      <label for="pago-efectivo">¿Con cuánto pagarás? (opcional, para llevarte el vuelto)</label>
      <input type="number" id="pago-efectivo" name="pago_efectivo" min="0" step="0.10" placeholder="Ej. 200">
    </div>
  </div>

  <p class="pago-error" id="pago-error" role="alert" hidden></p>
</fieldset>
