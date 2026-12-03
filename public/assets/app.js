/* =========================================================
   域魔修道·XZ · PHP 版  前端核心
   ========================================================= */
(function () {
  'use strict';

  const S = {
    token: localStorage.getItem('dy_token') || '',
    me: null,
    profile: null,
    view: 'home',
    busy: false,
  };

  const Views = {};
  const Actions = {};

  const $ = (sel, root) => (root || document).querySelector(sel);
  const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));

  const esc = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[c]));

  const fmt = (n) => Number(n || 0).toLocaleString('zh-CN');

  function pct(v, max) {
    if (!max) return 0;
    return Math.max(0, Math.min(100, (v / max) * 100));
  }

  async function api(path, method, body) {
    const headers = {};
    if (S.token) headers.Authorization = 'Bearer ' + S.token;
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    let res;
    try {
      res = await fetch(path, {
        method: method || 'GET',
        headers,
        body: body === undefined ? undefined : JSON.stringify(body),
        credentials: 'include',
      });
    } catch (e) {
      throw new Error('网络连接失败，请稍后再试');
    }
    let data = null;
    try { data = await res.json(); } catch (e) { data = null; }
    if (!res.ok) {
      if (res.status === 401 && S.token) {
        S.token = '';
        localStorage.removeItem('dy_token');
      }
      const err = new Error((data && (data.error || data.message)) || '请求失败（' + res.status + '）');
      err.status = res.status;
      err.data = data;
      throw err;
    }
    return data;
  }

  function toast(message, type) {
    const root = $('#toast-root');
    const el = document.createElement('div');
    el.className = 'toast ' + (type || '');
    el.textContent = message;
    root.appendChild(el);
    setTimeout(() => {
      el.style.transition = 'opacity .3s, transform .3s';
      el.style.opacity = '0';
      el.style.transform = 'translateY(6px)';
      setTimeout(() => el.remove(), 320);
    }, 2600);
  }

  function modal(html, options) {
    const root = $('#modal-root');
    root.innerHTML = '<div class="modal-mask"><div class="modal">' + html + '</div></div>';
    const mask = $('.modal-mask', root);
    mask.addEventListener('click', (e) => {
      if (e.target === mask && !(options && options.static)) closeModal();
    });
    const close = $('.modal-close', root);
    if (close) close.addEventListener('click', closeModal);
    return $('.modal', root);
  }

  function closeModal() {
    $('#modal-root').innerHTML = '';
  }

  function busy(el, on) {
    if (!el) return;
    if (on) {
      el.dataset.html = el.innerHTML;
      el.disabled = true;
      el.innerHTML = '施法中…';
    } else {
      el.disabled = false;
      if (el.dataset.html) el.innerHTML = el.dataset.html;
    }
  }

  async function run(el, fn) {
    if (S.busy) return;
    S.busy = true;
    busy(el, true);
    try {
      await fn();
    } catch (e) {
      toast(e.message || '出错了', 'err');
    } finally {
      S.busy = false;
      busy(el, false);
    }
  }

  function navigate(name) {
    if (('#' + name) === location.hash) {
      render();
    } else {
      location.hash = '#' + name;
    }
  }

  /* ---------------- 认证 ---------------- */
  function renderAuth(mode) {
    mode = mode || 'login';
    const app = $('#app');
    app.innerHTML = `
      <div class="auth-wrap">
        <div class="auth-card">
          <div class="auth-head">
            <div class="auth-mark">道</div>
            <h1>域魔修道·XZ</h1>
            <p>AIGC 驱动的文字修仙世界 · PHP 版</p>
          </div>
          <div class="auth-tabs">
            <div class="auth-tab ${mode === 'login' ? 'active' : ''}" data-act="auth-tab" data-mode="login">登录</div>
            <div class="auth-tab ${mode === 'register' ? 'active' : ''}" data-act="auth-tab" data-mode="register">注册</div>
          </div>
          <div id="auth-body">${mode === 'login' ? loginForm() : registerForm()}</div>
          <div class="auth-foot">建议使用 Chrome / Edge / Safari 访问</div>
        </div>
      </div>`;
  }

  function loginForm() {
    return `
      <form data-form="login" class="form-grid">
        <div><label>邮箱</label><input name="email" type="email" placeholder="you@example.com" required></div>
        <div><label>密码</label><input name="password" type="password" placeholder="至少 8 位" required></div>
        <button class="btn btn-primary btn-block" type="submit">踏入此界</button>
        <div class="center small muted">忘记密码？<a href="#" data-act="auth-reset">重置密码</a></div>
      </form>`;
  }

  function registerForm() {
    return `
      <form data-form="register" class="form-grid">
        <div><label>邮箱</label><input name="email" type="email" placeholder="用于登录与找回密码" required></div>
        <div><label>验证码</label>
          <div class="row"><input name="code" placeholder="6 位数字" required><button type="button" class="btn btn-sm" data-act="send-code">获取</button></div>
        </div>
        <div><label>密码</label><input name="password" type="password" placeholder="至少 8 位" required></div>
        <button class="btn btn-primary btn-block" type="submit">立下道基</button>
        <div class="center small muted">注册即代表同意本界规则</div>
      </form>`;
  }

  Actions['auth-tab'] = (el) => {
    const mode = el.dataset.mode;
    $$('.auth-tab').forEach((t) => t.classList.toggle('active', t.dataset.mode === mode));
    $('#auth-body').innerHTML = mode === 'login' ? loginForm() : registerForm();
  };

  Actions['send-code'] = (el) => run(el, async () => {
    const form = el.closest('form');
    const email = form.querySelector('[name=email]').value.trim();
    if (!email) return toast('请先填写邮箱', 'err');
    const data = await api('/api/auth/send-code', 'POST', { email, purpose: 'register' });
    toast(data.dev_code ? '验证码：' + data.dev_code + '（调试模式）' : data.message, 'ok');
  });

  Actions['form:login'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/auth/login', 'POST', {
      email: form.email.value.trim(),
      password: form.password.value,
    });
    S.token = data.token;
    localStorage.setItem('dy_token', S.token);
    S.me = data.user;
    toast(data.message, 'ok');
    await boot();
  });

  Actions['form:register'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/auth/register', 'POST', {
      email: form.email.value.trim(),
      code: form.code.value.trim(),
      password: form.password.value,
    });
    S.token = data.token;
    localStorage.setItem('dy_token', S.token);
    S.me = data.user;
    toast(data.message, 'ok');
    await boot();
  });

  Actions['auth-reset'] = (e) => {
    e.preventDefault();
    modal(`
      <button class="modal-close">×</button>
      <h3>重置密码</h3>
      <div class="modal-body">
        <form data-form="reset" class="form-grid">
          <div><label>邮箱</label><input name="email" type="email" required></div>
          <div><label>验证码</label>
            <div class="row"><input name="code" required><button type="button" class="btn btn-sm" data-act="send-code-reset">获取</button></div>
          </div>
          <div><label>新密码</label><input name="password" type="password" required></div>
          <button class="btn btn-primary btn-block" type="submit">重置</button>
        </form>
      </div>`);
  };

  Actions['send-code-reset'] = (el) => run(el, async () => {
    const form = el.closest('form');
    const data = await api('/api/auth/send-code', 'POST', { email: form.email.value.trim(), purpose: 'reset' });
    toast(data.dev_code ? '验证码：' + data.dev_code : data.message, 'ok');
  });

  Actions['form:reset'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/auth/reset-password', 'POST', {
      email: form.email.value.trim(),
      code: form.code.value.trim(),
      password: form.password.value,
    });
    closeModal();
    toast(data.message, 'ok');
  });

  /* ---------------- 创建角色 ---------------- */
  async function renderCreate() {
    const data = await api('/api/cultivator/options');
    const app = $('#app');
    app.innerHTML = `
      <div class="auth-wrap">
        <div class="auth-card" style="width:min(620px,100%)">
          <div class="auth-head">
            <div class="auth-mark">始</div>
            <h1>立道基</h1>
            <p>择灵根、定命格、修功法</p>
          </div>
          <form data-form="create-char" class="form-grid">
            <div class="form-row">
              <div><label>道号</label><input name="name" maxlength="12" placeholder="二至六字" required></div>
              <div><label>性别</label><select name="gender"><option>男</option><option>女</option></select></div>
            </div>
            <div>
              <label>灵根</label>
              <div class="tag-row" id="root-pick">
                ${data.roots.map((r) => `<label class="chip" style="cursor:pointer"><input type="radio" name="spirit_root" value="${r.element}" ${r.element === '金' ? 'checked' : ''} style="width:auto;margin-right:6px">${r.name}</label>`).join('')}
              </div>
              <div class="hint">灵根决定属性倾向与修炼速度。</div>
            </div>
            <div>
              <label>命格（可留空随机）</label>
              <select name="fate_code">
                <option value="">听天由命</option>
                ${data.fates.map((f) => `<option value="${f.code}">${f.name} · ${f.desc}</option>`).join('')}
              </select>
            </div>
            <div>
              <label>入门功法</label>
              <select name="technique_id">
                ${data.techniques.map((t) => `<option value="${t.id}">${t.name}（${t.element}）</option>`).join('')}
              </select>
            </div>
            <button class="btn btn-primary btn-block" type="submit">踏入仙途</button>
          </form>
        </div>
      </div>`;
  }

  Actions['form:create-char'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/cultivator/create', 'POST', {
      name: form.name.value.trim(),
      gender: form.gender.value,
      spirit_root: (form.querySelector('input[name=spirit_root]:checked') || {}).value || '金',
      fate_code: form.fate_code.value,
      technique_id: Number(form.technique_id.value),
    });
    toast(data.message, 'ok');
    await boot();
  });

  /* ---------------- 应用外壳 ---------------- */
  const NAV = [
    { name: 'home', label: '洞府', icon: '洞' },
    { name: 'character', label: '角色', icon: '人' },
    { name: 'inventory', label: '背包', icon: '包' },
    { name: 'training', label: '修行', icon: '修' },
    { name: 'world', label: '世界', icon: '界' },
    { sep: true },
    { name: 'alchemy', label: '炼丹', icon: '丹' },
    { name: 'forge', label: '炼器', icon: '器' },
    { name: 'arts', label: '百艺', icon: '艺' },
    { name: 'market', label: '坊市', icon: '市' },
    { name: 'auction', label: '拍卖', icon: '拍' },
    { sep: true },
    { name: 'sect', label: '宗门', icon: '宗' },
    { name: 'hunt', label: '围猎', icon: '猎' },
    { name: 'tower', label: '镇妖塔', icon: '塔' },
    { name: 'secret', label: '秘境', icon: '境' },
    { sep: true },
    { name: 'spiritfield', label: '灵田', icon: '田' },
    { name: 'beast', label: '灵兽', icon: '兽' },
    { name: 'rank', label: '排行', icon: '榜' },
    { name: 'social', label: '道友', icon: '友' },
    { name: 'sponsor', label: '功德', icon: '功' },
    { name: 'settings', label: '设置', icon: '设' },
  ];

  function renderShell() {
    const app = $('#app');
    const admin = S.me && S.me.is_admin;
    const navHtml = NAV.map((item) => {
      if (item.sep) return '<div class="nav-sep"></div>';
      return `<div class="nav-item ${S.view === item.name ? 'active' : ''}" data-act="nav" data-view="${item.name}">
        <span class="ni">${item.icon}</span><span>${item.label}</span></div>`;
    }).join('') + (admin
      ? '<div class="nav-sep"></div><div class="nav-item ' + (S.view === 'admin' ? 'active' : '') + '" data-act="nav" data-view="admin"><span class="ni">主</span><span>后台</span></div>'
      : '');

    app.innerHTML = `
      <div class="shell">
        <aside class="sidebar">
          <div class="brand">
            <div class="brand-mark">道</div>
            <div><div class="brand-name">域魔修道·XZ</div><div class="brand-sub">PHP · MYSQL 8</div></div>
          </div>
          <nav class="nav">${navHtml}</nav>
          <div class="sidebar-foot">愿你在万界中得一二知己</div>
        </aside>
        <main class="main">
          <div class="topbar">
            <div><h1 id="page-title">洞府</h1><div class="sub" id="page-sub">静坐修行，以待机缘</div></div>
            <div class="top-actions">
              <span class="chip">灵石 <b id="chip-stones">0</b></span>
              <span class="chip">声望 <b id="chip-rep">0</b></span>
              <button class="btn btn-sm btn-ghost" data-act="logout">退出</button>
            </div>
          </div>
          <div class="status-strip" id="status-strip"></div>
          <div id="view"></div>
        </main>
      </div>`;
    paintStatus();
  }

  function paintStatus() {
    const p = S.profile;
    if (!p) return;
    const c = p.cultivator;
    const s = p.stats;
    const el = $('#status-strip');
    if (!el) return;
    el.innerHTML = `
      <div class="status-name">
        <strong>${esc(c.name)}</strong>
        <span>${esc(c.realm_name)} · ${esc(c.spirit_root)}灵根</span>
      </div>
      <div class="bars">
        <div class="bar-block">
          <div class="bar-label"><span>气血</span><span>${fmt(c.hp)} / ${fmt(s.hp_max)}</span></div>
          <div class="bar hp"><i style="width:${pct(c.hp, s.hp_max)}%"></i></div>
        </div>
        <div class="bar-block">
          <div class="bar-label"><span>真元</span><span>${fmt(c.qi)} / ${fmt(s.qi_max)}</span></div>
          <div class="bar qi"><i style="width:${pct(c.qi, s.qi_max)}%"></i></div>
        </div>
        <div class="bar-block">
          <div class="bar-label"><span>修为</span><span>${fmt(c.exp)} / ${c.is_max_realm ? '圆满' : fmt(c.exp_to_next)}</span></div>
          <div class="bar exp"><i style="width:${c.is_max_realm ? 100 : pct(c.exp, c.exp_to_next)}%"></i></div>
        </div>
      </div>`;
    const stones = $('#chip-stones');
    if (stones) stones.textContent = fmt(c.spirit_stones);
    const rep = $('#chip-rep');
    if (rep) rep.textContent = fmt(c.reputation);
  }

  Actions['nav'] = (el) => navigate(el.dataset.view);

  Actions['logout'] = () => {
    api('/api/auth/logout', 'POST').catch(() => {});
    S.token = '';
    localStorage.removeItem('dy_token');
    S.me = null;
    S.profile = null;
    location.hash = '';
    renderAuth('login');
  };

  /* ---------------- 通用片段 ---------------- */
  function itemCard(item, opts) {
    opts = opts || {};
    const equipped = !!item.equipped;
    return `<div class="item-card ${equipped ? 'equipped' : ''}">
      <div class="ic-top">
        <div class="ic-name">${esc(item.name)}${item.quantity > 1 ? ' ×' + item.quantity : ''}</div>
        <span class="badge ${item.quality === '玄品' || item.quality === '地品' ? 'gold' : ''}">${esc(item.quality || '')}</span>
      </div>
      <div class="ic-props">${esc(item.prop_text || item.description || '')}</div>
      <div class="ic-actions">
        ${['weapon', 'armor', 'accessory'].includes(item.type)
          ? (equipped
            ? `<button class="btn btn-sm" data-act="unequip" data-id="${item.id}">卸下</button>`
            : `<button class="btn btn-sm" data-act="equip" data-id="${item.id}">装备</button>`)
          : ''}
        ${['pill', 'talisman'].includes(item.type) ? `<button class="btn btn-sm" data-act="use-item" data-id="${item.id}">使用</button>` : ''}
        ${item.type === 'manual' ? `<button class="btn btn-sm" data-act="learn-skill" data-id="${item.id}">参悟</button>` : ''}
        ${opts.sell ? `<button class="btn btn-sm btn-ghost" data-act="sell-item" data-id="${item.id}" data-name="${esc(item.name)}">寄售</button>` : ''}
      </div>
    </div>`;
  }

  function statGrid(stats) {
    return `<div class="stat-grid">
      ${[
        ['攻击', stats.attack], ['防御', stats.defense], ['气血', stats.hp_max],
        ['真元', stats.qi_max], ['身法', stats.speed], ['暴击', (Number(stats.crit || 0) * 100).toFixed(1) + '%'],
        ['闪避', (Number(stats.dodge || 0) * 100).toFixed(1) + '%'], ['命中', (Number(stats.hit || 0) * 100).toFixed(1) + '%'], ['气运', stats.luck],
      ].map(([k, v]) => `<div class="stat-cell"><div class="k">${k}</div><div class="v">${typeof v === 'string' ? v : fmt(v)}</div></div>`).join('')}
    </div>`;
  }

  async function refreshProfile() {
    S.profile = await api('/api/cultivator/profile');
    paintStatus();
    return S.profile;
  }

  /* ---------------- 洞府 ---------------- */
  Views.home = {
    title: '洞府',
    sub: '静坐修行，以待机缘',
    async render() {
      if (!S.profile) await refreshProfile();
      const p = S.profile;
      const c = p.cultivator;
      const s = p.stats;
      let daily = [];
      try { daily = (await api('/api/daily-tasks')).list; } catch (e) { daily = []; }
      const done = daily.filter((t) => t.done && !t.claimed);
      const retreat = c.retreat_until && new Date(c.retreat_until.replace(' ', 'T')) > new Date();
      return `
        <div class="grid grid-2">
          <div class="panel">
            <div class="panel-title"><h2>修行</h2><span>${esc(c.realm_name)} · ${esc(c.spirit_root)}灵根</span></div>
            <div class="quote">${esc(c.ai_background || c.root_desc || '山中无甲子，寒尽不知年。')}</div>
            <div class="mt14">
              <div class="bar-label"><span>修为</span><span>${fmt(c.exp)} / ${c.is_max_realm ? '圆满' : fmt(c.exp_to_next)}</span></div>
              <div class="bar exp"><i style="width:${c.is_max_realm ? 100 : pct(c.exp, c.exp_to_next)}%"></i></div>
            </div>
            <div class="row mt14">
              <button class="btn" data-act="cultivate" data-min="30">打坐 30 分</button>
              <button class="btn" data-act="cultivate" data-min="60">打坐 60 分</button>
              <button class="btn" data-act="cultivate" data-min="120">打坐 120 分</button>
            </div>
            <div class="row mt8">
              <button class="btn btn-ghost" data-act="retreat" data-hours="4">闭关 4 时辰</button>
              <button class="btn btn-ghost" data-act="retreat" data-hours="8">闭关 8 时辰</button>
              ${retreat ? `<button class="btn" data-act="retreat-collect">结束闭关</button>` : ''}
            </div>
            <div class="divider"></div>
            <div class="row">
              <div class="flex1">
                <div class="small muted">突破成功率</div>
                <div class="gold" style="font-size:18px">${(Math.min(0.95, 0.82 - c.stage * 0.06 + s.breakthrough_bonus) * 100).toFixed(0)}%</div>
              </div>
              <button class="btn btn-primary" data-act="breakthrough" ${c.exp < c.exp_to_next ? 'disabled' : ''}>
                ${c.is_max_realm ? '已至渡劫圆满' : '冲击下一境'}
              </button>
            </div>
            ${c.exp < c.exp_to_next ? `<div class="hint">修为圆满后方可突破。</div>` : ''}
          </div>

          <div class="stack">
            <div class="panel">
              <div class="panel-title"><h2>今日运势</h2><span>${c.divination_code ? '已占卜' : '未占卜'}</span></div>
              <div id="fortune-box" class="small muted">尚未知晓今日气机。</div>
              <div class="mt8"><button class="btn btn-sm" data-act="divine">焚香占卜</button></div>
            </div>
            <div class="panel">
              <div class="panel-title"><h2>属性</h2><span>战力 ${fmt(p.power || 0)}</span></div>
              ${statGrid(s)}
            </div>
          </div>
        </div>

        <div class="grid grid-3 mt14">
          <div class="panel">
            <div class="panel-title"><h2>每日任务</h2><span>${done.length} 项可领</span></div>
            <div class="list">
              ${daily.slice(0, 5).map((t) => `
                <div class="list-item">
                  <div class="li-main"><div class="li-title">${esc(t.title)}</div><div class="li-sub">${t.progress}/${t.target}</div></div>
                  ${t.claimed ? '<span class="badge">已领取</span>' : t.done
                    ? `<button class="btn btn-sm" data-act="claim-daily" data-id="${t.id}">领取</button>`
                    : `<span class="badge">${Math.floor((t.progress / t.target) * 100)}%</span>`}
                </div>`).join('') || '<div class="empty">暂无任务</div>'}
            </div>
          </div>
          <div class="panel">
            <div class="panel-title"><h2>快捷行事</h2></div>
            <div class="stack">
              <button class="btn btn-block" data-act="pve">外出历练</button>
              <button class="btn btn-block" data-act="nav" data-view="tower">挑战镇妖塔</button>
              <button class="btn btn-block" data-act="nav" data-view="secret">探索秘境</button>
              <button class="btn btn-block" data-act="nav" data-view="market">逛坊市</button>
            </div>
          </div>
          <div class="panel">
            <div class="panel-title"><h2>公告</h2></div>
            <div class="list" id="ann-list"><div class="muted small">加载中…</div></div>
          </div>
        </div>`;
    },
    async after() {
      try {
        const data = await api('/api/announcements');
        const el = $('#ann-list');
        if (el) {
          el.innerHTML = data.list.map((a) => `
            <div class="list-item"><div class="li-main"><div class="li-title">${esc(a.title)}</div>
            <div class="li-sub">${esc(a.content)}</div></div></div>`).join('') || '<div class="empty">暂无公告</div>';
        }
      } catch (e) { /* ignore */ }
    },
  };

  /* ---------------- 角色 ---------------- */
  Views.character = {
    title: '角色',
    sub: '道基、属性与神通',
    async render() {
      if (!S.profile) await refreshProfile();
      const p = S.profile;
      const c = p.cultivator;
      const s = p.stats;
      return `
        <div class="grid grid-2">
          <div class="panel">
            <div class="panel-title"><h2>${esc(c.name)}</h2><span>${esc(c.realm_name)}</span></div>
            <div class="kv"><span class="k">灵根</span><span class="v">${esc(c.spirit_root)} · ${esc(c.root_desc || '')}</span></div>
            <div class="kv"><span class="k">命格</span><span class="v">${esc(c.fate_name)} · ${esc(c.fate_desc || '')}</span></div>
            <div class="kv"><span class="k">功法</span><span class="v">${p.technique ? esc(p.technique.name) + ' · ' + esc(p.technique.quality) : '无'}</span></div>
            <div class="kv"><span class="k">宗门</span><span class="v">${p.sect ? esc(p.sect.name) + ' · ' + esc(p.sect.rank) : '散修'}</span></div>
            <div class="kv"><span class="k">战绩</span><span class="v">${fmt(c.wins)} 胜 / ${fmt(c.battles)} 战</span></div>
            <div class="kv"><span class="k">气运</span><span class="v">${fmt(s.luck)}</span></div>
            <div class="divider"></div>
            <div class="small muted">自由属性点：<b class="gold">${c.free_points}</b></div>
            ${c.free_points > 0 ? `
              <div class="row mt8" id="alloc-row">
                ${['strength:力量', 'physique:体魄', 'agility:身法', 'spirit:灵力', 'sense:神识', 'luck:气运'].map((pair) => {
                  const [k, label] = pair.split(':');
                  return `<button class="btn btn-sm" data-act="allocate" data-key="${k}">${label} +1</button>`;
                }).join('')}
              </div>` : ''}
          </div>
          <div class="panel">
            <div class="panel-title"><h2>神通</h2><span>${p.skills.length} 门</span></div>
            <div class="list">
              ${p.skills.map((sk) => `
                <div class="list-item">
                  <div class="li-main"><div class="li-title">${esc(sk.name)}</div>
                  <div class="li-sub">${esc(sk.kind)} · 威力 ${Number(sk.power).toFixed(2)} · 耗真元 ${sk.cost} · 冷却 ${sk.cooldown}</div></div>
                  <span class="badge">${esc(sk.element || '')}</span>
                </div>`).join('') || '<div class="empty">尚未习得神通</div>'}
            </div>
          </div>
        </div>
        <div class="panel mt14">
          <div class="panel-title"><h2>属性明细</h2><span>战力 ${fmt(p.power || 0)}</span></div>
          ${statGrid(s)}
        </div>`;
    },
  };

  Actions['allocate'] = (el) => run(el, async () => {
    const body = {};
    body[el.dataset.key] = 1;
    const data = await api('/api/cultivator/allocate', 'POST', body);
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  /* ---------------- 背包 ---------------- */
  Views.inventory = {
    title: '背包',
    sub: '法器、丹药与材料',
    async render() {
      const data = await api('/api/cultivator/inventory');
      return `
        <div class="panel">
          <div class="panel-title"><h2>储物袋</h2><span>${data.used} / ${data.capacity} 格</span></div>
          ${data.items.length ? `<div class="item-grid">${data.items.map((it) => itemCard(it, { sell: true })).join('')}</div>` : '<div class="empty">储物袋空空如也</div>'}
        </div>
        <div class="panel mt14">
          <div class="panel-title"><h2>功法一览</h2><span>可在宗门或坊市获取</span></div>
          <div class="list">
            ${data.techniques.map((t) => `
              <div class="list-item"><div class="li-main"><div class="li-title">${esc(t.name)}</div>
              <div class="li-sub">${esc(t.element)}行 · ${esc(t.quality)} · 修炼速度 +${(t.exp_bonus * 100).toFixed(0)}%</div></div>
              <span class="badge">${t.price > 0 ? fmt(t.price) + ' 灵石' : '入门'}</span></div>`).join('')}
          </div>
        </div>`;
    },
  };

  Actions['equip'] = (el) => run(el, async () => {
    const data = await api('/api/cultivator/equip', 'POST', { inventory_id: Number(el.dataset.id) });
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['unequip'] = (el) => run(el, async () => {
    const data = await api('/api/cultivator/unequip', 'POST', { inventory_id: Number(el.dataset.id) });
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['use-item'] = (el) => run(el, async () => {
    const data = await api('/api/cultivator/use-item', 'POST', { inventory_id: Number(el.dataset.id) });
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['learn-skill'] = (el) => run(el, async () => {
    const data = await api('/api/cultivator/learn-skill', 'POST', { inventory_id: Number(el.dataset.id) });
    toast(data.message, 'ok');
    render();
  });

  Actions['sell-item'] = (el) => {
    modal(`
      <button class="modal-close">×</button>
      <h3>寄售「${esc(el.dataset.name)}」</h3>
      <div class="modal-body">
        <form data-form="sell" class="form-grid">
          <input type="hidden" name="inventory_id" value="${el.dataset.id}">
          <div><label>数量</label><input name="quantity" type="number" value="1" min="1"></div>
          <div><label>单价（灵石）</label><input name="unit_price" type="number" value="100" min="1"></div>
          <button class="btn btn-primary btn-block" type="submit">挂上坊市</button>
        </form>
      </div>`);
  };

  Actions['form:sell'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/market/sell', 'POST', {
      inventory_id: Number(form.inventory_id.value),
      quantity: Number(form.quantity.value),
      unit_price: Number(form.unit_price.value),
    });
    closeModal();
    toast(data.message, 'ok');
    render();
  });

  /* ---------------- 战斗 ---------------- */
  function showBattle(data) {
    const result = data.result || {};
    const log = (result.log || []).map((line) => {
      let cls = 'line';
      if (line.startsWith('—')) cls += ' round';
      else if (line.includes('暴击')) cls += ' crit';
      else if (line.includes('回复')) cls += ' heal';
      else if (line.includes('伤害')) cls += ' hit';
      return `<div class="${cls}">${esc(line)}</div>`;
    }).join('');
    modal(`
      <button class="modal-close">×</button>
      <h3>${data.victory ? '胜' : '败'} · ${esc(result.attacker ? result.attacker.name : '')} 对阵 ${esc(result.defender ? result.defender.name : '')}</h3>
      <div class="vs">
        <div class="vs-side"><strong>${esc(result.attacker ? result.attacker.name : '')}</strong><span>气血 ${result.attacker ? fmt(result.attacker.hp) : 0} / ${result.attacker ? fmt(result.attacker.hp_max) : 0}</span>
          <div class="hp-mini"><i style="width:${pct(result.attacker ? result.attacker.hp : 0, result.attacker ? result.attacker.hp_max : 1)}%"></i></div></div>
        <div class="vs-mid">回合 ${result.rounds || 0}</div>
        <div class="vs-side"><strong>${esc(result.defender ? result.defender.name : '')}</strong><span>气血 ${result.defender ? fmt(result.defender.hp) : 0} / ${result.defender ? fmt(result.defender.hp_max) : 0}</span>
          <div class="hp-mini"><i style="width:${pct(result.defender ? result.defender.hp : 0, result.defender ? result.defender.hp_max : 1)}%"></i></div></div>
      </div>
      <div class="battle-log" id="battle-log">${log}</div>
      <div class="modal-body mt14">
        ${data.message ? `<div class="quote">${esc(data.message)}</div>` : ''}
        ${data.exp ? `<div class="small mt8">修为 +${fmt(data.exp)}${data.stones ? '　灵石 +' + fmt(data.stones) : ''}</div>` : ''}
        ${data.drops && data.drops.length ? `<div class="small mt8">战利品：${data.drops.map((d) => '物品 ×' + d.quantity).join('、')}</div>` : ''}
      </div>
      <div class="modal-foot"><button class="btn btn-primary" data-act="close-modal">收下</button></div>`);
    const box = $('#battle-log');
    if (box) box.scrollTop = box.scrollHeight;
  }

  Actions['close-modal'] = () => {
    closeModal();
    refreshProfile().then(render).catch(() => {});
  };

  Actions['pve'] = (el) => run(el, async () => {
    const data = await api('/api/battle/pve', 'POST', {});
    showBattle(data);
  });

  Actions['cultivate'] = (el) => run(el, async () => {
    const data = await api('/api/cultivator/cultivate', 'POST', { minutes: Number(el.dataset.min) });
    toast(data.message + (data.insight ? '（顿悟！）' : ''), 'ok');
    await refreshProfile();
    render();
  });

  Actions['retreat'] = (el) => run(el, async () => {
    const data = await api('/api/cultivator/retreat/start', 'POST', { hours: Number(el.dataset.hours) });
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['retreat-collect'] = (el) => run(el, async () => {
    const data = await api('/api/cultivator/retreat/collect', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['breakthrough'] = (el) => run(el, async () => {
    const data = await api('/api/cultivator/breakthrough', 'POST', {});
    modal(`
      <button class="modal-close">×</button>
      <h3>${data.success ? '破境' : '冲关失败'}</h3>
      <div class="modal-body">
        <div class="quote">${esc(data.message)}</div>
        ${data.success ? `<div class="mt14">成功率 ${(data.chance * 100).toFixed(1)}%　获得属性点 ${data.points}</div>` : `<div class="mt14">成功率 ${(data.chance * 100).toFixed(1)}%</div>`}
      </div>
      <div class="modal-foot"><button class="btn btn-primary" data-act="close-modal">知道了</button></div>`);
  });

  Actions['divine'] = (el) => run(el, async () => {
    const data = await api('/api/cultivator/divine', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['claim-daily'] = (el) => run(el, async () => {
    const data = await api('/api/daily-tasks/' + el.dataset.id + '/claim', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  /* ---------------- 渲染 ---------------- */
  async function render() {
    const name = (location.hash || '#home').slice(1).split('?')[0] || 'home';
    S.view = name;
    const view = Views[name];
    if (!view) {
      navigate('home');
      return;
    }
    if (!S.me) {
      renderAuth('login');
      return;
    }
    if (!S.profile && name !== 'home') {
      try { await refreshProfile(); } catch (e) { /* ignore */ }
    }
    if (!$('#view')) renderShell();
    const title = $('#page-title');
    const sub = $('#page-sub');
    if (title) title.textContent = view.title || '';
    if (sub) sub.textContent = view.sub || '';
    $$('.nav-item').forEach((el) => el.classList.toggle('active', el.dataset.view === name));
    const container = $('#view');
    container.innerHTML = '<div class="empty">正在推演天机…</div>';
    try {
      container.innerHTML = await view.render();
      if (view.after) await view.after();
    } catch (e) {
      container.innerHTML = `<div class="empty">${esc(e.message || '加载失败')}</div>`;
    }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function boot() {
    if (!S.token) {
      renderAuth('login');
      return;
    }
    try {
      const data = await api('/api/auth/me');
      S.me = data.user;
      if (!data.cultivator) {
        await renderCreate();
        return;
      }
      S.profile = data.cultivator;
      renderShell();
      await render();
    } catch (e) {
      if (e.status === 401) {
        S.token = '';
        localStorage.removeItem('dy_token');
        renderAuth('login');
        return;
      }
      toast(e.message, 'err');
      renderAuth('login');
    }
  }

  /* ---------------- 事件绑定 ---------------- */
  document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-act]');
    if (!el) return;
    const act = el.dataset.act;
    if (Actions[act]) {
      e.preventDefault();
      Actions[act](el, e);
    }
  });

  document.addEventListener('submit', (e) => {
    const form = e.target.closest('form[data-form]');
    if (!form) return;
    e.preventDefault();
    const name = 'form:' + form.dataset.form;
    if (Actions[name]) Actions[name](form, e);
  });

  window.addEventListener('hashchange', () => {
    if (S.me) render();
  });

  window.App = {
    state: S,
    api,
    toast,
    modal,
    closeModal,
    navigate,
    render,
    refreshProfile,
    showBattle,
    itemCard,
    statGrid,
    esc,
    fmt,
    pct,
    run,
    Views,
    Actions,
  };

  boot();
})();
