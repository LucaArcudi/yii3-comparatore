<?php

declare(strict_types=1);
?>
<svg class="app-public-illustration" viewBox="0 0 500 400" fill="none" aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="sky" x2="0" y2="1">
            <stop stop-color="#dfecff"/>
            <stop offset="1" stop-color="#c5ddff"/>
        </linearGradient>
        <linearGradient id="roof" x2="1" y2="1">
            <stop stop-color="#588bfb"/>
            <stop offset="1" stop-color="#2a55c4"/>
        </linearGradient>
        <linearGradient id="gold" x2="0.5" y2="1">
            <stop stop-color="#ffe17a"/>
            <stop offset="1" stop-color="#ffb528"/>
        </linearGradient>
        <path id="spark" d="M0-12Q1-1 11 0Q1 1 0 12Q-1 1-11 0Q-1-1 0-12"/>
    </defs>

    <!-- Cielo e sole -->
    <path fill="url(#sky)" d="M61 337C9 276 33 183 107 146C177 110 169 44 271 41C373 38 392 115 442 169C485 215 483 293 427 337Z"/>
    <circle cx="374" cy="94" r="44" fill="url(#gold)"/>
    <path d="M374 35V22M416 52L426 42M433 94H448M332 52L322 42" stroke="#ffc344" stroke-width="5" stroke-linecap="round"/>
    <path fill="#fff" d="M278 112a15 15 0 0 1 16-15a25 25 0 0 1 49 1a15 15 0 0 1 19 14Z"/>
    <path fill="#adcaff" d="M394 145a16 16 0 0 1 18-16a22 22 0 0 1 43-2a19 19 0 0 1 22 18Z"/>
    <ellipse cx="255" cy="347" rx="211" ry="15" fill="#dbe8ff"/>

    <!-- Casa e giardino -->
    <path d="M228 222L348 135L425 224V340H228Z" fill="#fff"/>
    <path d="M228 220H291V340H228Z" fill="#9bbaff"/>
    <path d="M389 184V143H410V209Z" fill="#628df0"/>
    <path d="M386 143H413" stroke="#274fa9" stroke-width="8" stroke-linecap="round"/>
    <path d="M200 225L266 135H351L281 225Z" fill="url(#roof)"/>
    <path d="M290 234L353 159L425 241V220L351 135L279 223Z" fill="#dce8ff"/>
    <path d="M199 225H281L351 135L434 228" stroke="#2548a3" stroke-width="12" stroke-linejoin="round" stroke-linecap="round"/>
    <circle cx="353" cy="205" r="15" fill="#4776dd" stroke="#d7e5ff" stroke-width="5"/>
    <path d="M353 191V219M339 205H367" stroke="#fff" stroke-width="3"/>
    <rect x="311" y="249" width="49" height="91" rx="4" fill="url(#roof)"/>
    <circle cx="350" cy="295" r="3" fill="#fff"/>
    <rect x="375" y="249" width="34" height="45" rx="3" fill="url(#gold)"/>
    <path d="M392 249V294M375 270H409" stroke="#fff" stroke-width="4"/>
    <path d="M368 340Q366 308 398 310C397 274 437 272 445 303Q473 302 469 340Z" fill="#43bda1"/>
    <path d="M383 340Q391 311 416 326Q448 293 465 340Z" fill="#219182"/>
    <path d="M112 340Q57 337 33 271Q91 271 112 340Z" fill="#36b69a"/>
    <path d="M108 339Q62 287 79 234Q120 261 108 339Z" fill="#77d9bd"/>
    <path d="M53 342H458" stroke="#95b5ee" stroke-width="5" stroke-linecap="round"/>

    <!-- Bolletta -->
    <g transform="rotate(-8 181 203)">
        <path d="M104 71H244L288 115V329Q288 343 274 343H104Q90 343 90 329V85Q90 71 104 71Z" fill="#20459a" opacity=".14"/>
        <path d="M96 62H236L280 106V320Q280 334 266 334H96Q82 334 82 320V76Q82 62 96 62Z" fill="#fff" stroke="#c6d9fc" stroke-width="2"/>
        <path d="M236 62L280 106H248Q236 106 236 94Z" fill="#9bbcff"/>
        <circle cx="132" cy="116" r="28" fill="url(#roof)"/>
        <path d="M136 94L117 119H129L127 137L147 111H135L138 94Z" fill="#fff"/>
        <g stroke-linecap="round" stroke-width="8">
            <path d="M178 113H227" stroke="#365bb5"/>
            <path d="M178 129H210M111 166H246M111 183H192M111 302H168" stroke="#cfdef7"/>
            <path d="M215 302H246" stroke="#618bef"/>
        </g>
        <rect x="109" y="236" width="20" height="35" rx="4" fill="#adcaff"/>
        <rect x="140" y="217" width="20" height="54" rx="4" fill="#6696fc"/>
        <rect x="171" y="229" width="20" height="42" rx="4" fill="#adcaff"/>
        <rect x="202" y="202" width="20" height="69" rx="4" fill="#3f6ad8"/>
        <rect x="233" y="215" width="20" height="56" rx="4" fill="#6696fc"/>
    </g>

    <!-- Moneta -->
    <circle cx="273" cy="317" r="55" fill="#163677" opacity=".12"/>
    <circle cx="267" cy="314" r="55" fill="#e99a19"/>
    <circle cx="267" cy="308" r="55" fill="url(#gold)"/>
    <circle cx="267" cy="308" r="44" stroke="#ffedac" stroke-width="4"/>
    <path d="M282 287C257 274 244 299 254 323Q263 340 283 330M246 302H274M246 315H271"
          stroke="#fff" stroke-width="8" stroke-linecap="round"/>
    <use href="#spark" x="48" y="133" fill="#729dff"/>
    <use href="#spark" x="233" y="32" fill="#ffc545"/>
    <use href="#spark" x="468" y="214" fill="#729dff"/>
    <use href="#spark" x="320" y="252" fill="#ffbf35"/>
</svg>
