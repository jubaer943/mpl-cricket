<x-layouts.master>
    <div class="bg-creamdark min-h-screen py-10">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 space-y-6">

            <!-- Back & Breadcrumb -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <a href="{{ route('tournament.fixture', ['tournament' => $fixture->tournament_id]) }}"
                    class="inline-block text-sm text-pitch font-semibold hover:underline">
                    ← ফিক্সচার ও পয়েন্ট টেবিলে ফিরুন
                </a>
                <span id="liveLastSync" class="text-xs text-ink/50"></span>
            </div>

            <!-- LIVE SCOREBOARD HEADER -->
            <div class="bg-pitchdark text-cream rounded-3xl p-6 sm:p-8 border border-gold/30 shadow-xl">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                    <div class="flex items-center gap-2 text-xs font-semibold">
                        <span id="matchStageBadge" class="px-3 py-1 rounded-full bg-gold/15 text-gold border border-gold/30"></span>
                        <span id="matchTournamentName" class="text-cream/70"></span>
                    </div>

                    <div id="matchStatusBadge"></div>
                </div>

                <!-- Teams & Scores -->
                <div class="grid sm:grid-cols-2 gap-4 mb-5">
                    <div class="bg-pitchdeep/80 rounded-2xl p-4 border border-gold/20 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div id="teamOneAvatar" class="w-11 h-11 rounded-full bg-gold text-pitchdark font-display font-800 flex items-center justify-center shrink-0 overflow-hidden"></div>
                            <div class="min-w-0">
                                <h2 id="teamOneName" class="font-display font-700 text-lg truncate"></h2>
                                <p id="teamOneOvers" class="text-xs text-cream/60"></p>
                            </div>
                        </div>
                        <p id="teamOneScore" class="font-display font-800 text-2xl sm:text-3xl text-gold shrink-0"></p>
                    </div>

                    <div class="bg-pitchdeep/80 rounded-2xl p-4 border border-gold/20 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div id="teamTwoAvatar" class="w-11 h-11 rounded-full bg-gold text-pitchdark font-display font-800 flex items-center justify-center shrink-0 overflow-hidden"></div>
                            <div class="min-w-0">
                                <h2 id="teamTwoName" class="font-display font-700 text-lg truncate"></h2>
                                <p id="teamTwoOvers" class="text-xs text-cream/60"></p>
                            </div>
                        </div>
                        <p id="teamTwoScore" class="font-display font-800 text-2xl sm:text-3xl text-gold shrink-0"></p>
                    </div>
                </div>

                <!-- Toss / Chase / CRR / RRR / Result Banner -->
                <div id="matchMetaWrap" class="space-y-2 text-sm text-center"></div>
            </div>

            <!-- RECENT BALLS STRIP -->
            <div class="bg-cream rounded-2xl p-5 border border-ink/10 shadow-sm">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-display font-700 text-base text-pitch">সাম্প্রতিক বল-বাই-বল</h3>
                    <span class="text-xs text-ink/50">সর্বশেষ বল বামে</span>
                </div>
                <div id="recentBallsPills" class="flex flex-wrap gap-2"></div>
            </div>

            <!-- FULL SCORECARD & COMMENTARY TABS -->
            <div class="bg-cream rounded-2xl border border-ink/10 shadow-sm overflow-hidden">
                <div class="flex flex-wrap border-b border-ink/10 bg-pitchdark text-cream">
                    <button id="tabBtnTeam1" type="button" onclick="setActiveTab('team1')"
                        class="tab-btn active flex-1 px-4 py-3 text-sm font-display font-700 text-center">
                        {{ $fixture->teamOne->name }}
                    </button>
                    <button id="tabBtnTeam2" type="button" onclick="setActiveTab('team2')"
                        class="tab-btn flex-1 px-4 py-3 text-sm font-display font-700 text-center">
                        {{ $fixture->teamTwo->name }}
                    </button>
                    <button id="tabBtnBalls" type="button" onclick="setActiveTab('balls')"
                        class="tab-btn flex-1 px-4 py-3 text-sm font-display font-700 text-center">
                        বল-বাই-বল বিবরণ
                    </button>
                </div>

                <div id="tabPanelTeam1" class="p-5 space-y-6"></div>
                <div id="tabPanelTeam2" class="p-5 space-y-6 hidden"></div>
                <div id="tabPanelBalls" class="p-5 hidden"></div>
            </div>

        </div>
    </div>

    <script>
        (function () {
            let matchData = @json($initialData);
            let activeTab = 'team1';
            let pollTimer = null;

            const liveUrl = @json(route('matches.live.data', $fixture));

            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            window.setActiveTab = function (tab) {
                activeTab = tab;
                ['team1', 'team2', 'balls'].forEach((name) => {
                    const btn = document.getElementById('tabBtn' + name.charAt(0).toUpperCase() + name.slice(1));
                    const panel = document.getElementById('tabPanel' + name.charAt(0).toUpperCase() + name.slice(1));
                    if (btn) btn.classList.toggle('active', name === tab);
                    if (panel) panel.classList.toggle('hidden', name !== tab);
                });
            };

            function renderAvatar(el, team) {
                if (team.logo) {
                    el.innerHTML = `<img src="${escapeHtml(team.logo)}" alt="${escapeHtml(team.name)}" class="w-full h-full object-cover">`;
                } else {
                    el.textContent = (team.name || 'TM').slice(0, 2).toUpperCase();
                }
            }

            function renderStatusBadge(status) {
                if (status === 'live') {
                    return `<span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-red-600 text-white text-xs font-bold">
                        <span class="w-2 h-2 rounded-full bg-white pulse-dot"></span> LIVE
                    </span>`;
                }
                if (status === 'completed') {
                    return `<span class="inline-block px-3 py-1 rounded-full bg-emerald-600 text-white text-xs font-bold">সমাপ্ত</span>`;
                }
                return `<span class="inline-block px-3 py-1 rounded-full bg-gold/20 text-gold text-xs font-bold">আসন্ন ম্যাচ</span>`;
            }

            function renderInningsPanel(team) {
                let battingHtml = `<p class="text-sm text-ink/50 italic">এখনো ব্যাটিং শুরু হয়নি।</p>`;
                if (team.batting && team.batting.length > 0) {
                    battingHtml = `
                        <div class="overflow-x-auto rounded-xl border border-ink/10">
                            <table class="min-w-full text-sm">
                                <thead class="bg-pitchdark/90 text-cream text-xs">
                                    <tr>
                                        <th class="px-4 py-2.5 text-left">ব্যাটার</th>
                                        <th class="px-3 py-2.5 text-left">আউট</th>
                                        <th class="px-3 py-2.5 text-center">রান</th>
                                        <th class="px-3 py-2.5 text-center">বল</th>
                                        <th class="px-3 py-2.5 text-center">৪</th>
                                        <th class="px-3 py-2.5 text-center">৬</th>
                                        <th class="px-3 py-2.5 text-center">S/R</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-ink/10 bg-white">
                                    ${team.batting.map((b) => `
                                        <tr>
                                            <td class="px-4 py-2.5 font-semibold text-ink whitespace-nowrap">${escapeHtml(b.name)}</td>
                                            <td class="px-3 py-2.5 text-xs text-ink/60 whitespace-nowrap">${escapeHtml(b.out_type)}</td>
                                            <td class="px-3 py-2.5 text-center font-bold text-pitch">${b.runs}</td>
                                            <td class="px-3 py-2.5 text-center">${b.balls}</td>
                                            <td class="px-3 py-2.5 text-center">${b.fours}</td>
                                            <td class="px-3 py-2.5 text-center">${b.sixes}</td>
                                            <td class="px-3 py-2.5 text-center text-ink/70">${escapeHtml(b.sr)}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>`;
                }

                let bowlingHtml = `<p class="text-sm text-ink/50 italic">বোলিং তথ্য এখনো নেই।</p>`;
                if (team.bowling_against && team.bowling_against.length > 0) {
                    bowlingHtml = `
                        <div class="overflow-x-auto rounded-xl border border-ink/10">
                            <table class="min-w-full text-sm">
                                <thead class="bg-pitchdark/90 text-cream text-xs">
                                    <tr>
                                        <th class="px-4 py-2.5 text-left">বোলার</th>
                                        <th class="px-3 py-2.5 text-center">ওভার</th>
                                        <th class="px-3 py-2.5 text-center">মেইডেন</th>
                                        <th class="px-3 py-2.5 text-center">রান</th>
                                        <th class="px-3 py-2.5 text-center">উইকেট</th>
                                        <th class="px-3 py-2.5 text-center">ইকোনমি</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-ink/10 bg-white">
                                    ${team.bowling_against.map((bw) => `
                                        <tr>
                                            <td class="px-4 py-2.5 font-semibold text-ink whitespace-nowrap">${escapeHtml(bw.name)}</td>
                                            <td class="px-3 py-2.5 text-center">${escapeHtml(bw.overs)}</td>
                                            <td class="px-3 py-2.5 text-center">${bw.maidens}</td>
                                            <td class="px-3 py-2.5 text-center">${bw.runs}</td>
                                            <td class="px-3 py-2.5 text-center font-bold text-maroon">${bw.wickets}</td>
                                            <td class="px-3 py-2.5 text-center text-ink/70">${escapeHtml(bw.economy)}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>`;
                }

                return `
                    <div>
                        <h4 class="font-display font-700 text-pitch mb-2">🏏 ব্যাটিং — ${escapeHtml(team.name)}</h4>
                        ${battingHtml}
                    </div>
                    <div>
                        <h4 class="font-display font-700 text-maroon mb-2">⚾ বোলিং</h4>
                        ${bowlingHtml}
                    </div>`;
            }

            function renderMatch(data) {
                document.getElementById('matchStageBadge').textContent =
                    `${data.match_type_label}${data.match_number ? ' · ম্যাচ #' + data.match_number : ''}`;
                document.getElementById('matchTournamentName').textContent = data.tournament_name || '';
                document.getElementById('matchStatusBadge').innerHTML = renderStatusBadge(data.status);
                document.getElementById('liveLastSync').textContent =
                    data.status === 'live' ? `লাইভ আপডেট: ${data.updated_at}` : `সর্বশেষ তথ্য: ${data.updated_at}`;

                renderAvatar(document.getElementById('teamOneAvatar'), data.team_one);
                renderAvatar(document.getElementById('teamTwoAvatar'), data.team_two);
                document.getElementById('teamOneName').textContent = data.team_one.name;
                document.getElementById('teamTwoName').textContent = data.team_two.name;
                document.getElementById('teamOneScore').textContent = data.team_one.score || '—';
                document.getElementById('teamTwoScore').textContent = data.team_two.score || '—';
                document.getElementById('teamOneOvers').textContent = data.team_one.overs
                    ? `(${data.team_one.overs} / ${data.total_overs} ওভার)`
                    : 'ব্যাটিং বাকি';
                document.getElementById('teamTwoOvers').textContent = data.team_two.overs
                    ? `(${data.team_two.overs} / ${data.total_overs} ওভার)`
                    : 'ব্যাটিং বাকি';

                const metaParts = [];
                if (data.toss_text) {
                    metaParts.push(`<p class="text-goldlight text-xs">🪙 ${escapeHtml(data.toss_text)}</p>`);
                }
                if (data.status === 'live') {
                    const statsChips = [
                        `<span class="px-3 py-1 rounded-full bg-pitch/80 border border-gold/25 text-xs">ইনিংস ${data.current_innings}: <strong>${escapeHtml(data.batting_team_name || '')}</strong></span>`,
                        `<span class="px-3 py-1 rounded-full bg-pitch/80 border border-gold/25 text-xs">CRR: <strong class="text-gold">${escapeHtml(data.crr)}</strong></span>`
                    ];
                    if (data.target_runs) {
                        statsChips.push(`<span class="px-3 py-1 rounded-full bg-pitch/80 border border-gold/25 text-xs">টার্গেট: <strong class="text-gold">${data.target_runs}</strong></span>`);
                    }
                    if (data.rrr !== null && data.runs_needed !== null && data.balls_remaining !== null) {
                        statsChips.push(`<span class="px-3 py-1 rounded-full bg-maroon/80 text-cream text-xs font-semibold">${data.balls_remaining} বলে প্রয়োজন ${data.runs_needed} রান (RRR: ${escapeHtml(data.rrr)})</span>`);
                    }
                    metaParts.push(`<div class="flex flex-wrap items-center justify-center gap-2 pt-1">${statsChips.join('')}</div>`);
                } else if (data.status === 'completed') {
                    const resultText = data.result_description || (data.winner_name ? `${data.winner_name} জয়ী` : 'ম্যাচ সমাপ্ত');
                    metaParts.push(`<p class="text-emerald-300 font-display font-700 text-base">🏆 ${escapeHtml(resultText)}</p>`);
                    if (data.man_of_the_match) {
                        metaParts.push(`<p class="text-gold text-xs font-semibold">⭐ ম্যান অফ দ্য ম্যাচ: ${escapeHtml(data.man_of_the_match)}</p>`);
                    }
                }
                document.getElementById('matchMetaWrap').innerHTML = metaParts.join('');

                // Recent Balls Pills
                const pillsEl = document.getElementById('recentBallsPills');
                if (data.recent_balls && data.recent_balls.length > 0) {
                    pillsEl.innerHTML = data.recent_balls.slice(0, 12).map((ball) => {
                        let cls = 'bg-pitch/10 text-pitch border-pitch/20';
                        if (ball.is_wicket) cls = 'bg-red-600 text-white border-red-600';
                        else if (ball.total_runs >= 6) cls = 'bg-gold text-pitchdark border-gold';
                        else if (ball.total_runs === 4) cls = 'bg-emerald-600 text-white border-emerald-600';
                        else if (ball.extra_type) cls = 'bg-amber-100 text-amber-900 border-amber-300';

                        return `<span class="inline-flex items-center justify-center min-w-[38px] h-9 px-2 rounded-full border font-bold text-xs ${cls}" title="${escapeHtml(ball.over_ball)} - ${escapeHtml(ball.bowler)} to ${escapeHtml(ball.batsman)}">${escapeHtml(ball.badge)}</span>`;
                    }).join('');
                } else {
                    pillsEl.innerHTML = `<p class="text-xs text-ink/50">এখনো কোনো বল রেকর্ড করা হয়নি।</p>`;
                }

                // Scorecard panels
                document.getElementById('tabPanelTeam1').innerHTML = renderInningsPanel(data.team_one);
                document.getElementById('tabPanelTeam2').innerHTML = renderInningsPanel(data.team_two);

                // Ball-by-ball list
                const ballsPanel = document.getElementById('tabPanelBalls');
                if (data.recent_balls && data.recent_balls.length > 0) {
                    ballsPanel.innerHTML = `<div class="divide-y divide-ink/10">${data.recent_balls.map((ball) => `
                        <div class="py-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                            <div>
                                <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-pitchdark text-gold mr-2">
                                    ইনিংস ${ball.innings} · ${escapeHtml(ball.over_ball)}
                                </span>
                                <span class="font-semibold text-ink">${escapeHtml(ball.bowler)}</span>
                                <span class="text-ink/50">→</span>
                                <span class="font-semibold text-ink">${escapeHtml(ball.batsman)}</span>
                            </div>
                            <div class="font-bold ${ball.is_wicket ? 'text-red-600' : 'text-pitch'}">
                                ${ball.is_wicket
                                    ? `OUT (${escapeHtml(ball.wicket_type || 'wicket')}${ball.dismissed ? ' · ' + escapeHtml(ball.dismissed) : ''}${ball.assisted_by ? ' · ' + escapeHtml(ball.assisted_by) : ''})`
                                    : `${ball.total_runs} রান${ball.extra_type ? ' (' + escapeHtml(ball.extra_type) + ')' : ''}`}
                            </div>
                        </div>
                    `).join('')}</div>`;
                } else {
                    ballsPanel.innerHTML = `<p class="text-sm text-ink/50">এখনো কোনো বল-বাই-বল বিবরণ নেই।</p>`;
                }
            }

            async function pollLive() {
                try {
                    const res = await fetch(liveUrl, { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) return;
                    matchData = await res.json();
                    renderMatch(matchData);

                    if (matchData.status !== 'live' && pollTimer) {
                        clearInterval(pollTimer);
                        pollTimer = null;
                    }
                } catch (e) {
                    // ignore transient polling errors
                }
            }

            renderMatch(matchData);
            if (matchData.status === 'live') {
                pollTimer = setInterval(pollLive, 3000);
            }
        })();
    </script>
</x-layouts.master>
