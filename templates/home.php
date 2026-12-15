<?php
// Ubicación de cada centro según el mapa de la red (solo presentación).
$centerPlaces = [
    'Alfa' => ['Ciudad de Panamá', 'Provincia de Panamá'],
    'Beta' => ['Penonomé', 'Provincia de Coclé'],
    'Gama' => ['David', 'Provincia de Chiriquí'],
];
?>
<section class="intro" aria-labelledby="intro-title">
    <div class="intro-hero">
        <img class="intro-media" src="<?= e($basePath) ?>/assets/img/centro-medico.png" alt="" width="1376" height="768" fetchpriority="high">
        <div class="container intro-copy">
            <p class="kicker">Centro Médico PanaSalud</p>
            <h1 id="intro-title">Que vivir con salud, sea tu <span class="underline-swoosh">mejor historia.</span></h1>
            <p class="intro-lede">Reserva tu consulta en línea, sin filas ni llamadas, en cualquiera de nuestros centros en Panamá.</p>
            <div class="intro-actions">
                <a class="button button-accent" href="<?= e($basePath) ?>/access">Agendar una cita</a>
                <a class="text-link" href="<?= e($basePath) ?>/patient/login">Ya tengo cuenta <svg class="icon"><use href="#i-arrow"/></svg></a>
            </div>
        </div>
    </div>
    <div class="container">
        <dl class="facts">
            <div><dt>Llámanos</dt><dd><a href="tel:+5073001234">+507 300-1234</a></dd></div>
            <div><dt>Horario</dt><dd>Lun. a vie., 7:00 a. m. – 7:00 p. m.</dd></div>
            <div><dt>Centros</dt><dd>Ciudad de Panamá · Penonomé · David</dd></div>
        </dl>
    </div>
</section>

<section id="como-funciona" class="block" aria-labelledby="pasos-title">
    <div class="container split">
        <header class="split-head">
            <h2 id="pasos-title">Agendar es sencillo</h2>
            <p>Crea tu cuenta una sola vez y desde ahí manejas todas tus citas.</p>
        </header>
        <ol class="steps">
            <li><span class="steps-n">1</span><div><h3>Busca un horario</h3><p>Filtra por centro, especialidad, médico y fecha para ver los cupos disponibles.</p></div></li>
            <li><span class="steps-n">2</span><div><h3>Reserva</h3><p>Elige el horario que mejor te convenga y revisa los datos de la cita.</p></div></li>
            <li><span class="steps-n">3</span><div><h3>Confirma y listo</h3><p>Tu cita queda guardada en tu cuenta; puedes consultarla cuando quieras.</p></div></li>
        </ol>
    </div>
</section>

<section id="centros" class="block block-tint" aria-labelledby="centros-title">
    <div class="container">
        <header class="block-head">
            <h2 id="centros-title">Nuestros centros</h2>
            <p>De la capital a Chiriquí.</p>
        </header>
        <div class="centers">
            <img class="centers-map" src="<?= e($basePath) ?>/assets/img/mapa-centros.png" alt="Mapa de Panamá con la ubicación de los centros Alfa en Ciudad de Panamá, Beta en Penonomé y Gama en David" width="1376" height="768" loading="lazy">
            <ul class="centers-list">
                <?php foreach ($centers as $center): $place = $centerPlaces[$center['name']] ?? null; ?>
                <li>
                    <strong><?= e($center['name']) ?></strong>
                    <span><?= $place ? e($place[0]) : 'Panamá' ?></span>
                    <?php if ($place): ?><small><?= e($place[1]) ?></small><?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php if (!$centers): ?><p class="notice notice-info">La información de los centros no está disponible en este momento.</p><?php endif; ?>
        </div>
    </div>
</section>

<section id="contacto" class="block" aria-labelledby="contacto-title">
    <div class="container split">
        <header class="split-head">
            <h2 id="contacto-title">¿Tienes dudas?</h2>
            <p>Escríbenos o llámanos, con gusto te orientamos.</p>
        </header>
        <ul class="contact-list">
            <li><span>Teléfono</span><a href="tel:+5073001234">+507 300-1234</a></li>
            <li><span>Correo</span><a href="mailto:contacto@panasalud.com">contacto@panasalud.com</a></li>
            <li><span>Instagram</span><a href="https://www.instagram.com/panasalud.pa" target="_blank" rel="noopener noreferrer">@panasalud.pa</a></li>
            <li><span>Facebook</span><a href="https://www.facebook.com/panasalud.pa" target="_blank" rel="noopener noreferrer">/panasalud.pa</a></li>
        </ul>
    </div>
</section>
