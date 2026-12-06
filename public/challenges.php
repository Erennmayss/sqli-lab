<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Layout;

Layout::renderHeader('Challenge Mode', 'challenges', 'challenges');
?>
<section class="panel scenario-hero">
    <div class="hero-meta-row">
        <span class="tag tag-cyan">7 Défis Pratiques</span>
        <span class="tag tag-violet">Validation temps réel sur le moteur SQLi-LAB</span>
    </div>
    <p class="hero-desc">
        Mettez vos connaissances en pratique : chaque défi exécute réellement votre payload contre le scénario vulnérable
        et vérifie que l'implémentation sécurisée neutralise l'attaque.
    </p>
    <div class="challenge-scorebar">
        <div>Score actuel : <strong id="challenge-score" class="text-cyan">0 / 0 pts</strong></div>
        <div>Défis validés : <strong id="challenge-solved" class="text-emerald">0 / 7</strong></div>
    </div>
</section>

<section id="challenges-list" class="challenges-grid">
    <div class="panel"><div class="empty-state">Chargement des défis...</div></div>
</section>
<?php
Layout::renderFooter();
