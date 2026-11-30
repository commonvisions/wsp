<div id="topholder">
    <div id="togglenav">
        <i class="fa-solid fa-bars"></i>
    </div>
    <div id="logoutarea">
        <span id="modelink" role="button" tabindex="0" aria-label="Farbschema wechseln (<?php echo $darkModes[$darkMode]['label']; ?>)" title="Farbschema: <?php echo $darkModes[$darkMode]['label']; ?>">
            <i class="fa-solid <?php echo $darkModes[$darkMode]['icon']; ?>" aria-hidden="true"></i>
        </span>
        <span id="modelink-status" class="sr-only" role="status"></span>
    <span id="userlink">
            <a href="/<?php echo $_SESSION['wspvars']['wspbasedir']; ?>/userprefs.php">
                <i class="fa-solid fa-user-circle"></i></a>
        </span>
        <span id="cntdwn"><b></b></span>
        <span id="logoutlink">
            <a href="/<?php echo $_SESSION['wspvars']['wspbasedir']; ?>/logout.php">
                <i class="fa-solid fa-right-from-bracket"></i></a>
        </span>
        <script>
            (() => {
                const stylesheet = document.getElementById('wsp-darkmode');
                if (!stylesheet) {
                    return;
                }

                const button = document.getElementById('modelink');
                const icon = button.querySelector('i');
                const status = document.getElementById('modelink-status');
                const modes = <?php echo json_encode($darkModes); ?>;
                const order = ['false', 'true', 'null'];
                let current = <?php echo json_encode($darkMode); ?>;
                const endpoint = <?php echo json_encode('/' . trim($_SESSION['wspvars']['wspbasedir'] ?? 'wsp', '/') . '/api/ajax.wspvars.php', JSON_HEX_TAG); ?>;

                button.addEventListener('click', async () => {
                    if (button.hasAttribute('aria-disabled')) {
                        return;
                    }
                    const next = order[(order.indexOf(current) + 1) % order.length];
                    button.setAttribute('aria-disabled', 'true');
                    status.textContent = '';
                    try {
                        const response = await fetch(endpoint, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify({ name: 'darkmode', value: JSON.parse(next) })
                        });
                        const result = await response.json();
                        if (!response.ok || !result.updated) {
                            throw new Error('Das Farbschema konnte nicht gespeichert werden.');
                        }
                        current = String(result.value);
                        const mode = modes[current];
                        stylesheet.media = mode.media;
                        icon.className = 'fa-solid ' + mode.icon;
                        button.title = 'Farbschema: ' + mode.label;
                        button.setAttribute('aria-label', 'Farbschema wechseln (' + mode.label + ')');
                    } catch {
                        status.textContent = 'Das Farbschema konnte nicht gespeichert werden.';
                    } finally {
                        button.removeAttribute('aria-disabled');
                    }
                });

                button.addEventListener('keydown', event => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        if (!event.repeat) {
                            button.click();
                        }
                    }
                });
            })();

            (() => {
                const display = document.querySelector('#cntdwn b');
                const logoutUrl = document.querySelector('#logoutlink a').href;
                const timeoutMinutes = <?php echo intval($_SESSION['wspvars']['autologout']); ?>;
                const deadline = Date.now() + timeoutMinutes * 60000;

                function updateCountdown() {
                    const remaining = deadline - Date.now();
                    if (remaining <= 0) {
                        window.location.href = logoutUrl;
                        return;
                    }

                    const seconds = Math.ceil(remaining / 1000);
                    display.textContent = [
                        Math.floor(seconds / 3600),
                        Math.floor(seconds / 60) % 60,
                        seconds % 60
                    ].map(value => String(value).padStart(2, '0')).join(':');

                    setTimeout(updateCountdown, remaining - (seconds - 1) * 1000);
                }

                updateCountdown();
            })();

            $('#togglenav').on('click', function() {
                const body = $('body').toggleClass('collapsed');
                document.cookie = `collapsed=${body.hasClass('collapsed') ? '1' : '0'}; Path=/; SameSite=Lax`;
            });

        </script>
    </div>
</div>
