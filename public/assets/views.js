/* =========================================================
   域魔修道·XZ · PHP 版  业务页面
   ========================================================= */
(function () {
  'use strict';

  const {
    api, toast, modal, closeModal, navigate, render, refreshProfile,
    showBattle, itemCard, statGrid, esc, fmt, pct, run, Views, Actions, state,
  } = window.App;

  const empty = (text) => `<div class="empty">${esc(text || '空空如也')}</div>`;
  const bar = (label, value, max, cls) => `
    <div class="bar-block">
      <div class="bar-label"><span>${esc(label)}</span><span>${fmt(value)} / ${fmt(max)}</span></div>
      <div class="bar ${cls || ''}"><i style="width:${pct(value, max)}%"></i></div>
    </div>`;
  const timeLeft = (seconds) => {
    if (!seconds || seconds <= 0) return '已就绪';
    if (seconds < 3600) return Math.floor(seconds / 60) + ' 分钟';
    return Math.floor(seconds / 3600) + ' 小时 ' + Math.floor((seconds % 3600) / 60) + ' 分';
  };
  const typeName = (t) => ({
    weapon: '法器', armor: '护甲', accessory: '饰物', pill: '丹药', material: '材料',
    manual: '残卷', talisman: '符箓', seed: '种子', beast: '灵兽',
  }[t] || t || '');

  /* =========================================================
     炼丹 / 炼器
     ========================================================= */
  function craftView(kind) {
    const isAlchemy = kind === 'alchemy';
    return {
      title: isAlchemy ? '炼丹' : '炼器',
      sub: isAlchemy ? '以草木金石，炼天地精华' : '采五金之精，铸法器之魂',
      async render() {
        const [data, inv, catalog] = await Promise.all([
          api(isAlchemy ? '/api/alchemy/formulas' : '/api/forge/blueprints'),
          api('/api/cultivator/inventory'),
          api('/api/items'),
        ]);
        const names = {};
        (catalog.list || []).forEach((it) => { names[it.id] = it.name; });
        const list = isAlchemy ? data.formulas : data.blueprints;
        const m = data.mastery || { level: 0, exp: 0, next_level_exp: 60 };
        const owned = {};
        inv.items.forEach((it) => { owned[it.item_id] = (owned[it.item_id] || 0) + it.quantity; });

        return `
          <div class="panel mb14">
            <div class="panel-title"><h2>${isAlchemy ? '丹道造诣' : '器道造诣'}</h2><span>成功 ${m.success_count || 0} 次</span></div>
            <div class="row">
              <div class="flex1">${bar('熟练度', m.exp || 0, m.next_level_exp || 60, 'exp')}</div>
              <div class="gold" style="font-size:22px">${m.level} 级</div>
            </div>
          </div>
          <div class="grid grid-2">
            ${(list || []).map((f) => {
              const mats = (f.materials || []).map((x) => {
                const have = owned[x.item_id] || 0;
                return `<span class="badge ${have >= x.quantity ? 'green' : 'red'}">${esc(names[x.item_id] || ('物品#' + x.item_id))} ${have}/${x.quantity}</span>`;
              }).join(' ');
              const need = (f.mastery_req || 0) > (m.level || 0);
              return `<div class="panel">
                <div class="panel-title"><h2>${esc(f.name)}</h2><span>${esc(f.family || '')}</span></div>
                <div class="small muted">${esc(f.description || '')}</div>
                <div class="tag-row mt8">${mats}</div>
                <div class="kv mt8"><span class="k">消耗灵石</span><span class="v">${fmt(f.stone_cost)}</span></div>
                <div class="kv"><span class="k">基础成功率</span><span class="v">${(Number(f.base_success) * 100).toFixed(0)}%</span></div>
                <div class="kv"><span class="k">造诣要求</span><span class="v">${f.mastery_req} 级</span></div>
                <button class="btn btn-primary btn-block mt8" data-act="craft" data-kind="${kind}" data-id="${f.id}" ${need ? 'disabled' : ''}>
                  ${need ? '造诣不足' : (isAlchemy ? '开炉炼丹' : '生火锻器')}
                </button>
              </div>`;
            }).join('') || empty('暂无配方')}
          </div>`;
      },
    };
  }

  Views.alchemy = craftView('alchemy');
  Views.forge = craftView('forge');

  Actions['craft'] = (el) => run(el, async () => {
    const kind = el.dataset.kind;
    const data = await api(kind === 'alchemy' ? '/api/alchemy/brew' : '/api/forge/craft', 'POST', {
      [kind === 'alchemy' ? 'formula_id' : 'blueprint_id']: Number(el.dataset.id),
    });
    modal(`
      <button class="modal-close">×</button>
      <h3>${data.success ? '成' : '败'}</h3>
      <div class="modal-body">
        <div class="quote">${esc(data.message)}</div>
        <div class="mt14 small muted">
          成功率 ${(Number(data.chance) * 100).toFixed(1)}%　熟练度 +${data.exp || 0}
        </div>
      </div>
      <div class="modal-foot"><button class="btn btn-primary" data-act="close-modal">知道了</button></div>`);
  });

  /* =========================================================
     坊市
     ========================================================= */
  Views.market = {
    title: '坊市',
    sub: '百货陈列，童叟无欺',
    async render() {
      const [goods, listings, black, rep] = await Promise.all([
        api('/api/market/goods'),
        api('/api/market/listings'),
        api('/api/black-market'),
        api('/api/reputation-shop'),
      ]);
      return `        <div class="panel mb14">
          <div class="panel-title"><h2>坊市货架</h2><span>系统供货</span></div>
          <div class="item-grid">
            ${(goods.list || []).map((g) => `
              <div class="item-card">
                <div class="ic-top"><div class="ic-name">${esc(g.name)}</div><span class="badge">${esc(g.quality)}</span></div>
                <div class="ic-props">${esc(g.description || typeName(g.type))}</div>
                <div class="row">
                  <span class="gold small flex1">${fmt(g.base_price)} 灵石</span>
                  <button class="btn btn-sm" data-act="buy-goods" data-id="${g.id}" data-name="${esc(g.name)}" data-price="${g.base_price}">购买</button>
                </div>
              </div>`).join('') || empty('货架空了')}
          </div>
        </div>

        <div class="grid grid-2">
          <div class="panel">
            <div class="panel-title"><h2>道友寄售</h2><span>${listings.total || 0} 件</span></div>
            <div class="list">
              ${(listings.list || []).slice(0, 12).map((l) => `
                <div class="list-item">
                  <div class="li-main"><div class="li-title">${esc(l.name)} ×${l.quantity}</div>
                  <div class="li-sub">卖家 ${esc(l.seller_name)} · ${esc(l.quality || '')}</div></div>
                  <div class="row">
                    <span class="gold small">${fmt(l.unit_price)}</span>
                    <button class="btn btn-sm" data-act="buy-listing" data-id="${l.id}">买下</button>
                  </div>
                </div>`).join('') || empty('暂无寄售')}
            </div>
          </div>

          <div class="stack">
            <div class="panel">
              <div class="panel-title"><h2>黑市</h2><span>来路不明</span></div>
              <div class="list">
                ${(black.list || []).map((b) => `
                  <div class="list-item">
                    <div class="li-main"><div class="li-title">${esc(b.name)} ×${b.quantity}</div>
                    <div class="li-sub">${esc(b.seller_alias)} · ${esc(b.description || '')}</div></div>
                    <div class="row">
                      <span class="gold small">${fmt(b.price * b.quantity)}</span>
                      <button class="btn btn-sm" data-act="buy-black" data-id="${b.id}">交易</button>
                    </div>
                  </div>`).join('') || empty('今夜无人赴约')}
              </div>
            </div>
            <div class="panel">
              <div class="panel-title"><h2>声望商店</h2><span>以声望换机缘</span></div>
              <div class="list">
                ${(rep.list || []).map((r) => `
                  <div class="list-item">
                    <div class="li-main"><div class="li-title">${esc(r.name)}</div><div class="li-sub">${esc(r.quality || '')}</div></div>
                    <div class="row">
                      <span class="small muted">${r.cost} 声望</span>
                      <button class="btn btn-sm" data-act="buy-rep" data-id="${r.id}">兑换</button>
                    </div>
                  </div>`).join('') || empty('暂无可兑换之物')}
              </div>
            </div>
          </div>
        </div>`;
    },
  };

  Actions['buy-goods'] = (el) => run(el, async () => {
    const qty = Number(window.prompt('购买数量（单价 ' + el.dataset.price + ' 灵石）', '1') || 1);
    const data = await api('/api/market/buy', 'POST', { item_id: Number(el.dataset.id), quantity: qty });
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['buy-listing'] = (el) => run(el, async () => {
    const data = await api('/api/market/listings/' + el.dataset.id + '/buy', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['buy-black'] = (el) => run(el, async () => {
    const data = await api('/api/black-market/' + el.dataset.id + '/buy', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['buy-rep'] = (el) => run(el, async () => {
    const data = await api('/api/reputation-shop/' + el.dataset.id + '/buy', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  /* =========================================================
     拍卖行
     ========================================================= */
  Views.auction = {
    title: '拍卖行',
    sub: '一槌定音，价高者得',
    async render() {
      const [data, mine] = await Promise.all([api('/api/auction/listings'), api('/api/trade/mine')]);
      return `
        <div class="grid grid-2">
          <div class="panel">
            <div class="panel-title"><h2>正在拍卖</h2><span>${data.total || 0} 件</span></div>
            <div class="list">
              ${(data.list || []).map((a) => `
                <div class="list-item">
                  <div class="li-main">
                    <div class="li-title">${esc(a.name)} ×${a.quantity}</div>
                    <div class="li-sub">卖家 ${esc(a.seller_name)} · 当前 ${fmt(a.current_price)} 灵石
                      ${a.highest_bidder_name ? ' · ' + esc(a.highest_bidder_name) + ' 领先' : ''}</div>
                  </div>
                  <div class="row">
                    ${a.buyout_price > 0 ? `<button class="btn btn-sm btn-primary" data-act="buyout" data-id="${a.id}">一口价 ${fmt(a.buyout_price)}</button>` : ''}
                    <button class="btn btn-sm" data-act="bid" data-id="${a.id}" data-current="${a.current_price}">出价</button>
                  </div>
                </div>`).join('') || empty('暂无拍品')}
            </div>
          </div>
          <div class="stack">
            <div class="panel">
              <div class="panel-title"><h2>送上拍台</h2><span>从储物袋中选择</span></div>
              <form data-form="auction-create" class="form-grid">
                <div><label>物品</label>
                  <select name="inventory_id" required>
                    <option value="">请选择</option>
                    ${mineOptions()}
                  </select>
                </div>
                <div class="form-row">
                  <div><label>数量</label><input name="quantity" type="number" value="1" min="1"></div>
                  <div><label>起拍价</label><input name="start_price" type="number" value="100" min="1"></div>
                </div>
                <div><label>一口价（0 为不设）</label><input name="buyout_price" type="number" value="0" min="0"></div>
                <button class="btn btn-primary btn-block" type="submit">送上拍卖台</button>
              </form>
            </div>
            <div class="panel">
              <div class="panel-title"><h2>我的寄售与拍品</h2></div>
              <div class="small muted">寄售 ${(mine.market || []).length} 件 · 拍品 ${(mine.auction || []).length} 件</div>
              ${(mine.market || []).map((l) => `<div class="kv"><span class="k">${esc(l.name)} ×${l.quantity}</span><span class="v">${fmt(l.unit_price)} 灵石</span></div>`).join('')}
              ${(mine.auction || []).map((a) => `<div class="kv"><span class="k">${esc(a.name)} ×${a.quantity}</span><span class="v">当前 ${fmt(a.current_price)}</span></div>`).join('')}
            </div>
          </div>
        </div>`;
    },
  };

  let inventoryCache = null;
  async function mineOptions() {
    if (!inventoryCache) {
      const inv = await api('/api/cultivator/inventory');
      inventoryCache = inv.items.filter((it) => !it.equipped);
    }
    return inventoryCache.map((it) => `<option value="${it.id}">${esc(it.name)} ×${it.quantity}</option>`).join('');
  }

  Actions['form:auction-create'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/auction/create', 'POST', {
      inventory_id: Number(form.inventory_id.value),
      quantity: Number(form.quantity.value),
      start_price: Number(form.start_price.value),
      buyout_price: Number(form.buyout_price.value),
    });
    toast(data.message, 'ok');
    inventoryCache = null;
    render();
  });

  Actions['bid'] = (el) => run(el, async () => {
    const current = Number(el.dataset.current || 0);
    const amount = Number(window.prompt('出价（需高于 ' + current + ' 灵石）', String(current + 10)) || 0);
    const data = await api('/api/auction/' + el.dataset.id + '/bid', 'POST', { amount });
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['buyout'] = (el) => run(el, async () => {
    const data = await api('/api/auction/' + el.dataset.id + '/buyout', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  /* =========================================================
     宗门
     ========================================================= */
  Views.sect = {
    title: '宗门',
    sub: '同门共修，福祸相依',
    async render() {
      const data = await api('/api/sects');
      const mine = data.mine;
      const rank = data.rank;
      return `
        ${mine ? `
          <div class="panel mb14">
            <div class="panel-title"><h2>${esc(mine.name)}</h2><span>${esc(rank ? rank.current : mine.rank || '')}</span></div>
            <div class="grid grid-3">
              <div class="stat-cell"><div class="k">门人</div><div class="v">${mine.members || 0}</div></div>
              <div class="stat-cell"><div class="k">贡献点</div><div class="v">${fmt(mine.contribution || 0)}</div></div>
              <div class="stat-cell"><div class="k">教义</div><div class="v small">${esc(mine.doctrine || '')}</div></div>
            </div>
            <div class="row mt14">
              <button class="btn" data-act="sect-detail" data-id="${mine.id}">进入山门</button>
              <button class="btn btn-ghost" data-act="sect-promote">晋升（需 ${rank && rank.next ? rank.next.need : '—'} 贡献）</button>
              <button class="btn btn-danger" data-act="sect-leave">退出宗门</button>
            </div>
          </div>` : ''}
        <div class="grid grid-2">
          ${(data.list || []).map((s) => `
            <div class="panel">
              <div class="panel-title"><h2>${esc(s.name)}</h2><span>${esc(s.element || '')}行</span></div>
              <div class="small muted">${esc(s.description || s.doctrine || '')}</div>
              <div class="tag-row mt8">
                <span class="badge">门人 ${s.members || 0}</span>
                <span class="badge">修炼加成 +${(Number(s.exp_bonus) * 100).toFixed(0)}%</span>
                <span class="badge">${s.level_req ? '需 ' + s.level_req + ' 层修为' : '无门槛'}</span>
              </div>
              <div class="mt8">
                ${mine ? (mine.id === s.id
                  ? '<span class="badge gold">已拜入</span>'
                  : '<span class="badge">需先退出当前宗门</span>')
                  : `<button class="btn btn-primary btn-block" data-act="sect-join" data-id="${s.id}">拜入山门</button>`}
              </div>
            </div>`).join('') || empty('尚无宗门')}
        </div>`;
    },
  };

  Actions['sect-join'] = (el) => run(el, async () => {
    const data = await api('/api/sects/' + el.dataset.id + '/join', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['sect-leave'] = (el) => run(el, async () => {
    const data = await api('/api/sects/leave', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['sect-promote'] = (el) => run(el, async () => {
    const data = await api('/api/sects/promote', 'POST', {});
    toast(data.message, 'ok');
    render();
  });

  Actions['sect-detail'] = (el) => run(el, async () => {
    const data = await api('/api/sects/' + el.dataset.id);
    const s = data.sect;
    modal(`
      <button class="modal-close">×</button>
      <h3>${esc(s.name)}</h3>
      <div class="modal-body">
        <div class="small muted">${esc(s.description || '')}</div>
        <div class="divider"></div>
        <div class="small gold">宗门任务</div>
        <div class="list mt8">
          ${(s.tasks || []).map((t) => `
            <div class="list-item">
              <div class="li-main"><div class="li-title">${esc(t.title)}</div>
              <div class="li-sub">${t.progress}/${t.target} · 奖励 ${t.reward_exp} 修为 ${t.reward_contribution} 贡献</div></div>
              ${t.done && !t.claimed ? `<button class="btn btn-sm" data-act="sect-task" data-id="${t.id}">领取</button>` : `<span class="badge">${t.claimed ? '已领取' : '进行中'}</span>`}
            </div>`).join('') || '<div class="muted small">暂无任务</div>'}
        </div>
        <div class="small gold mt14">宗门商店</div>
        <div class="list mt8">
          ${(s.shop || []).map((it) => `
            <div class="list-item">
              <div class="li-main"><div class="li-title">${esc(it.name)}</div><div class="li-sub">${esc(it.quality || '')}</div></div>
              <button class="btn btn-sm" data-act="sect-buy" data-id="${it.id}">${it.cost} 贡献</button>
            </div>`).join('') || '<div class="muted small">暂无商品</div>'}
        </div>
      </div>`);
  });

  Actions['sect-task'] = (el) => run(el, async () => {
    const data = await api('/api/sects/tasks/' + el.dataset.id + '/claim', 'POST', {});
    toast(data.message, 'ok');
    closeModal();
    render();
  });

  Actions['sect-buy'] = (el) => run(el, async () => {
    const data = await api('/api/sects/shop/' + el.dataset.id + '/buy', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  /* =========================================================
     镇妖塔 / 切磋
     ========================================================= */
  Views.tower = {
    title: '镇妖塔',
    sub: '层层妖影，步步惊心',
    async render() {
      if (!state.profile) await refreshProfile();
      const c = state.profile.cultivator;
      const next = (c.tower_best || 0) + 1;
      let opponents = [];
      try { opponents = (await api('/api/battle/search?keyword=')).list || []; } catch (e) { opponents = []; }
      return `
        <div class="grid grid-2">
          <div class="panel">
            <div class="panel-title"><h2>镇妖塔</h2><span>今日剩余 ${c.tower_attempts} 次</span></div>
            <div class="center" style="padding:24px 0">
              <div class="muted small">最高层数</div>
              <div class="gold" style="font-size:42px;letter-spacing:.1em">${c.tower_best || 0}</div>
              <div class="small muted mt8">第 ${next} 层的妖物正在等你</div>
            </div>
            <button class="btn btn-primary btn-block" data-act="tower-fight" data-floor="${next}" ${c.tower_attempts <= 0 ? 'disabled' : ''}>
              ${c.tower_attempts <= 0 ? '今日次数已尽' : '挑战第 ' + next + ' 层'}
            </button>
            <div class="hint">每五层可得额外宝物，每十层必得上品法器。</div>
          </div>
          <div class="panel">
            <div class="panel-title"><h2>论剑切磋</h2><span>不损耗气血</span></div>
            <div class="list">
              ${opponents.filter((o) => o.id !== c.id).slice(0, 8).map((o) => `
                <div class="list-item">
                  <div class="li-main"><div class="li-title">${esc(o.name)}</div>
                  <div class="li-sub">${esc(o.realm_name || '')} · 战力 ${fmt(o.power || 0)}</div></div>
                  <button class="btn btn-sm" data-act="arena" data-id="${o.id}">切磋</button>
                </div>`).join('') || empty('尚无可切磋之人')}
            </div>
          </div>
        </div>`;
    },
  };

  Actions['tower-fight'] = (el) => run(el, async () => {
    const data = await api('/api/battle/tower', 'POST', { floor: Number(el.dataset.floor) });
    showBattle(data);
    await refreshProfile();
  });

  Actions['arena'] = (el) => run(el, async () => {
    const data = await api('/api/battle/arena', 'POST', { opponent_id: Number(el.dataset.id) });
    showBattle(data);
    await refreshProfile();
  });

  /* =========================================================
     秘境
     ========================================================= */
  Views.secret = {
    title: '秘境',
    sub: '古洞天开，机缘与凶险并存',
    async render() {
      const data = await api('/api/secret-realms');
      const running = (data.runs || []).find((r) => r.status === 'running');
      return `
        ${running ? `
          <div class="panel mb14">
            <div class="panel-title"><h2>正在探索：${esc(running.realm_name)}</h2><span>${running.progress} 关已破</span></div>
            <div class="small muted">入口将在 ${esc(running.expires_at)} 关闭</div>
            <button class="btn btn-primary mt8" data-act="secret-next" data-id="${running.id}">迎战下一关</button>
          </div>` : ''}
        <div class="grid grid-2">
          ${(data.realms || []).map((r) => `
            <div class="panel">
              <div class="panel-title"><h2>${esc(r.name)}</h2><span>${r.locked ? '修为不足' : '可进入'}</span></div>
              <div class="small muted">${esc(r.description || '')}</div>
              <div class="tag-row mt8">
                <span class="badge">守卫 ${(r.guards || []).length}</span>
                <span class="badge">首领 ${esc((r.boss || {}).name || '未知')}</span>
                <span class="badge">冷却 ${r.cooldown_hours} 时辰</span>
              </div>
              <div class="small muted mt8">
                通关奖励：${fmt((r.rewards || {}).stones || 0)} 灵石 · ${fmt((r.rewards || {}).exp || 0)} 修为
              </div>
              <button class="btn btn-primary btn-block mt8" data-act="secret-enter" data-id="${r.id}"
                ${r.locked || r.cooldown_left > 0 ? 'disabled' : ''}>
                ${r.locked ? '修为不足' : r.cooldown_left > 0 ? '机缘未至（' + timeLeft(r.cooldown_left) + '）' : '踏入秘境'}
              </button>
            </div>`).join('') || empty('尚无秘境开放')}
        </div>
        <div class="panel mt14">
          <div class="panel-title"><h2>探索记录</h2></div>
          <div class="list">
            ${(data.runs || []).slice(0, 8).map((r) => `
              <div class="list-item">
                <div class="li-main"><div class="li-title">${esc(r.realm_name)}</div>
                <div class="li-sub">${r.progress} 关 · ${esc(r.created_at || '')}</div></div>
                <span class="badge ${r.status === 'cleared' ? 'green' : r.status === 'failed' ? 'red' : ''}">${esc(r.status)}</span>
              </div>`).join('') || empty('尚未探索过秘境')}
          </div>
        </div>`;
    },
  };

  Actions['secret-enter'] = (el) => run(el, async () => {
    const data = await api('/api/secret-realms/' + el.dataset.id + '/enter', 'POST', {});
    toast(data.message, 'ok');
    render();
  });

  Actions['secret-next'] = (el) => run(el, async () => {
    const data = await api('/api/secret-realms/runs/' + el.dataset.id + '/next', 'POST', {});
    showBattle(data);
    await refreshProfile();
    if (data.rewards) {
      modal(`
        <button class="modal-close">×</button>
        <h3>秘境通关</h3>
        <div class="modal-body">
          <div class="quote">${esc(data.message)}</div>
          <div class="mt14 small">灵石 +${fmt(data.rewards.stones)}　修为 +${fmt(data.rewards.exp)}
            ${data.rewards.reputation ? '　声望 +' + data.rewards.reputation : ''}</div>
        </div>
        <div class="modal-foot"><button class="btn btn-primary" data-act="close-modal">收下</button></div>`);
    }
  });

  /* =========================================================
     灵田
     ========================================================= */
  Views.spiritfield = {
    title: '灵田',
    sub: '一畦灵草，静待春生',
    async render() {
      const [field, inv] = await Promise.all([api('/api/spirit-field'), api('/api/cultivator/inventory')]);
      const seeds = inv.items.filter((it) => it.type === 'seed');
      return `
        <div class="grid grid-3">
          ${(field.plots || []).map((p) => `
            <div class="panel">
              <div class="panel-title"><h2>第 ${Number(p.plot) + 1} 块</h2><span>${p.seed_item_id ? (p.ready ? '已成熟' : '生长中') : '空闲'}</span></div>
              <div class="center" style="padding:18px 0">
                <div style="font-size:30px">${p.ready ? '🌿' : p.seed_item_id ? '🌱' : '◯'}</div>
                <div class="small muted mt8">${p.seed_item_id ? esc(p.seed_name || '灵草') : '尚未栽种'}</div>
                ${p.seed_item_id ? `<div class="small mt8">${p.ready ? '可以收成了' : '还需 ' + esc(p.ready_in || '')}</div>` : ''}
              </div>
              ${p.ready
                ? `<button class="btn btn-primary btn-block" data-act="field-harvest" data-id="${p.plot}">收成</button>`
                : `<div class="row">
                    <select class="flex1" id="seed-${p.plot}">
                      ${seeds.map((s) => `<option value="${s.item_id}">${esc(s.name)} ×${s.quantity}</option>`).join('') || '<option value="">没有种子</option>'}
                    </select>
                    <button class="btn btn-sm" data-act="field-plant" data-id="${p.plot}" ${seeds.length ? '' : 'disabled'}>栽种</button>
                  </div>`}
            </div>`).join('')}
        </div>
        <div class="panel mt14">
          <div class="panel-title"><h2>种子袋</h2></div>
          ${seeds.length ? `<div class="tag-row">${seeds.map((s) => `<span class="badge green">${esc(s.name)} ×${s.quantity}</span>`).join('')}</div>` : empty('背包里没有种子，可去坊市购买')}
        </div>`;
    },
  };

  Actions['field-plant'] = (el) => run(el, async () => {
    const plot = el.dataset.id;
    const seed = document.getElementById('seed-' + plot);
    const data = await api('/api/spirit-field/plant', 'POST', {
      plot: Number(plot),
      seed_item_id: Number(seed ? seed.value : 24),
    });
    toast(data.message, 'ok');
    render();
  });

  Actions['field-harvest'] = (el) => run(el, async () => {
    const data = await api('/api/spirit-field/' + el.dataset.id + '/harvest', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  /* =========================================================
     灵兽
     ========================================================= */
  Views.beast = {
    title: '灵兽',
    sub: '山中相伴，生死与共',
    async render() {
      const data = await api('/api/beasts');
      return `
        <div class="panel mb14">
          <div class="panel-title"><h2>驯兽</h2><span>每次 300 灵石</span></div>
          <div class="row">
            <div class="flex1 small muted">气运越高，越容易驯服稀有灵兽。灵兽可为出战提供攻击与气血加成。</div>
            <button class="btn btn-primary" data-act="beast-capture">入山驯兽</button>
          </div>
        </div>
        <div class="grid grid-3">
          ${(data.list || []).map((b) => `
            <div class="panel ${b.active ? 'item-card equipped' : ''}">
              <div class="panel-title"><h2>${esc(b.name)}</h2><span>Lv.${b.level}</span></div>
              <div class="tag-row">
                <span class="badge">${esc(b.element || '无')}属性</span>
                <span class="badge">攻击 +${b.attack_bonus}</span>
                <span class="badge">气血 +${b.hp_bonus}</span>
              </div>
              <div class="row mt8">
                <button class="btn btn-sm" data-act="beast-feed" data-id="${b.id}">喂养（灵草×3）</button>
                ${b.active ? '<span class="badge gold">出战中</span>' : `<button class="btn btn-sm btn-ghost" data-act="beast-active" data-id="${b.id}">出战</button>`}
              </div>
            </div>`).join('') || empty('还没有灵兽相伴')}
        </div>`;
    },
  };

  Actions['beast-capture'] = (el) => run(el, async () => {
    const data = await api('/api/beasts/capture', 'POST', {});
    toast(data.message, data.success ? 'ok' : 'err');
    await refreshProfile();
    render();
  });

  Actions['beast-feed'] = (el) => run(el, async () => {
    const data = await api('/api/beasts/' + el.dataset.id + '/feed', 'POST', {});
    toast(data.message, 'ok');
    render();
  });

  Actions['beast-active'] = (el) => run(el, async () => {
    const data = await api('/api/beasts/' + el.dataset.id + '/active', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  /* =========================================================
     排行
     ========================================================= */
  Views.rank = {
    title: '排行',
    sub: '万界之中，谁主沉浮',
    async render() {
      const type = this.type || 'realm';
      const [board, mine] = await Promise.all([
        api('/api/rankings?type=' + type + '&size=30'),
        api('/api/rankings/mine'),
      ]);
      const types = [['realm', '境界'], ['power', '战力'], ['tower', '镇妖塔'], ['wealth', '灵石'], ['wins', '胜场'], ['sect', '贡献']];
      return `
        <div class="panel mb14">
          <div class="row">
            ${types.map(([k, label]) => `<button class="btn btn-sm ${type === k ? 'btn-primary' : 'btn-ghost'}" data-act="rank-type" data-type="${k}">${label}</button>`).join('')}
          </div>
          <div class="tag-row mt14">
            <span class="chip">境界第 ${mine.realm} 名</span>
            <span class="chip">战力第 ${mine.power || '—'} 名</span>
            <span class="chip">镇妖塔第 ${mine.tower} 名</span>
            <span class="chip">灵石第 ${mine.wealth} 名</span>
            <span class="chip">共 ${mine.total} 位修士</span>
          </div>
        </div>
        <div class="panel">
          <div class="panel-title"><h2>${types.find((t) => t[0] === type)[1]}榜</h2><span>前 ${(board.list || []).length} 名</span></div>
          <div class="list">
            ${(board.list || []).map((row) => `
              <div class="list-item">
                <div class="li-main">
                  <div class="li-title"><span class="gold">${row.rank}.</span> ${esc(row.name)}</div>
                  <div class="li-sub">${esc(row.realm_name || '')} · 战力 ${fmt(row.power || 0)}</div>
                </div>
                <div class="li-right">
                  ${type === 'wealth' ? fmt(row.spirit_stones) + ' 灵石' : ''}
                  ${type === 'tower' ? '第 ' + (row.tower_best || 0) + ' 层' : ''}
                  ${type === 'wins' ? row.wins + ' 胜' : ''}
                  ${type === 'sect' ? fmt(row.sect_contribution) + ' 贡献' : ''}
                  ${type === 'realm' || type === 'power' ? '战力 ' + fmt(row.power || 0) : ''}
                </div>
              </div>`).join('') || empty('榜单尚空')}
          </div>
        </div>`;
    },
  };

  Actions['rank-type'] = (el) => {
    Views.rank.type = el.dataset.type;
    render();
  };

  /* =========================================================
     道友（聊天 / 邮件 / 好友 / 师徒 / 日志）
     ========================================================= */
  Views.social = {
    title: '道友',
    sub: '独修不如共修',
    async render() {
      const channel = this.channel || 'world';
      const [chat, friends, mails, mentors, journals] = await Promise.all([
        api('/api/chat?channel=' + channel),
        api('/api/friends'),
        api('/api/mails'),
        api('/api/mentorships'),
        api('/api/journals'),
      ]);
      return `
        <div class="grid grid-2">
          <div class="panel">
            <div class="panel-title">
              <h2>${channel === 'world' ? '世界频道' : '宗门频道'}</h2>
              <span>
                <button class="btn-link" data-act="chat-channel" data-channel="world">世界</button> ·
                <button class="btn-link" data-act="chat-channel" data-channel="sect">宗门</button>
              </span>
            </div>
            <div class="chat-box">
              <div class="chat-list" id="chat-list">
                ${(chat.list || []).map((m) => `
                  <div class="chat-line"><span class="who">${esc(m.sender_name)}</span>${esc(m.content)}
                    <span class="when">${esc((m.created_at || '').slice(5, 16))}</span></div>`).join('') || empty('尚无人言语')}
              </div>
              <form class="chat-input" data-form="chat">
                <input name="content" placeholder="说点什么…" maxlength="200" autocomplete="off">
                <button class="btn btn-primary btn-sm" type="submit">发言</button>
              </form>
            </div>
          </div>

          <div class="stack">
            <div class="panel">
              <div class="panel-title"><h2>邮件</h2><span>${(mails.list || []).filter((m) => !m.is_read).length} 封未读</span></div>
              <div class="list">
                ${(mails.list || []).slice(0, 6).map((m) => `
                  <div class="list-item">
                    <div class="li-main"><div class="li-title">${m.is_read ? '' : '<span class="red">●</span> '}${esc(m.title)}</div>
                    <div class="li-sub">${esc((m.created_at || '').slice(0, 16))}</div></div>
                    <button class="btn btn-sm" data-act="mail-read" data-id="${m.id}">阅读</button>
                  </div>`).join('') || empty('没有信件')}
              </div>
            </div>
            <div class="panel">
              <div class="panel-title"><h2>道友</h2><span>${(friends.friends || []).length} 位</span></div>
              <div class="list">
                ${(friends.friends || []).map((f) => `
                  <div class="list-item"><div class="li-main"><div class="li-title">${esc(f.name)}</div>
                  <div class="li-sub">${esc(f.realm !== undefined ? realmOf(f.realm, f.stage) : '')}</div></div></div>`).join('') || empty('尚无道友')}
              </div>
              <div class="row mt8">
                <input id="friend-id" placeholder="对方角色 ID" style="max-width:120px">
                <button class="btn btn-sm" data-act="friend-add">添加</button>
              </div>
              ${(friends.incoming || []).length ? `<div class="tag-row mt8">${friends.incoming.map((r) => `
                <span class="chip">${esc(r.name)} <button class="btn-link" data-act="friend-accept" data-id="${r.id}">接受</button></span>`).join('')}</div>` : ''}
            </div>
            <div class="panel">
              <div class="panel-title"><h2>师徒</h2></div>
              <div class="small muted">
                ${mentors.as_apprentice ? '师父：' + esc(mentors.as_apprentice.mentor_name) : '尚未拜师'}
                ${mentors.apprentices && mentors.apprentices.length ? ' · 弟子 ' + mentors.apprentices.length + ' 人' : ''}
              </div>
              <div class="row mt8">
                <input id="mentor-id" placeholder="前辈角色 ID" style="max-width:120px">
                <button class="btn btn-sm" data-act="mentor-bind">拜师</button>
              </div>
            </div>
          </div>
        </div>

        <div class="panel mt14">
          <div class="panel-title"><h2>修行日志</h2><span>众人所记</span></div>
          <div class="list">
            ${(journals.list || []).slice(0, 10).map((j) => `
              <div class="list-item">
                <div class="li-main"><div class="li-title">${esc(j.title)}</div>
                <div class="li-sub">${esc(j.name)} · ${esc((j.created_at || '').slice(0, 16))}</div>
                <div class="li-sub">${esc((j.content || '').slice(0, 80))}</div></div>
              </div>`).join('') || empty('还没有人写下修行心得')}
          </div>
          <form data-form="journal" class="form-grid mt14">
            <div class="form-row">
              <div><label>标题</label><input name="title" maxlength="60" required></div>
              <div><label>是否公开</label><select name="is_public"><option value="1">公开</option><option value="0">私密</option></select></div>
            </div>
            <div><label>正文</label><textarea name="content" required></textarea></div>
            <button class="btn btn-primary btn-block" type="submit">记下这一笔</button>
          </form>
        </div>`;
    },
  };

  function realmOf(realm, stage) {
    const names = ['炼气', '筑基', '金丹', '元婴', '化神', '炼虚', '合体', '大乘', '渡劫'];
    const stages = ['初期', '中期', '后期', '圆满'];
    return (names[realm] || '未知') + (stages[stage] || '');
  }

  Actions['chat-channel'] = (el) => {
    Views.social.channel = el.dataset.channel;
    render();
  };

  Actions['form:chat'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/chat', 'POST', { channel: Views.social.channel || 'world', content: form.content.value });
    form.content.value = '';
    const box = document.getElementById('chat-list');
    if (box) {
      box.insertAdjacentHTML('beforeend', `<div class="chat-line"><span class="who">${esc(data.sender_name)}</span>${esc(data.content)}<span class="when">刚刚</span></div>`);
      box.scrollTop = box.scrollHeight;
    }
  });

  Actions['mail-read'] = (el) => run(el, async () => {
    const data = await api('/api/mails/' + el.dataset.id + '/read', 'POST', {});
    modal(`
      <button class="modal-close">×</button>
      <h3>${esc(data.mail.title)}</h3>
      <div class="modal-body">
        <div class="quote">${esc(data.mail.content)}</div>
        <div class="small muted mt8">${esc(data.mail.created_at || '')}</div>
      </div>
      <div class="modal-foot"><button class="btn btn-primary" data-act="close-modal">关闭</button></div>`);
    render();
  });

  Actions['friend-add'] = (el) => run(el, async () => {
    const input = document.getElementById('friend-id');
    const data = await api('/api/friends/' + Number(input.value) + '/add', 'POST', {});
    toast(data.message, 'ok');
    input.value = '';
    render();
  });

  Actions['friend-accept'] = (el) => run(el, async () => {
    const data = await api('/api/friends/requests/' + el.dataset.id + '/accept', 'POST', {});
    toast(data.message, 'ok');
    render();
  });

  Actions['mentor-bind'] = (el) => run(el, async () => {
    const input = document.getElementById('mentor-id');
    const data = await api('/api/mentorships/bind', 'POST', { mentor_id: Number(input.value) });
    toast(data.message, 'ok');
    input.value = '';
    render();
  });

  Actions['form:journal'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/journals', 'POST', {
      title: form.title.value,
      content: form.content.value,
      is_public: form.is_public.value === '1',
    });
    toast(data.message, 'ok');
    form.reset();
    render();
  });

  /* =========================================================
     功德
     ========================================================= */
  Views.sponsor = {
    title: '功德',
    sub: '一念善起，福报自来',
    async render() {
      const data = await api('/api/sponsors');
      return `
        <div class="grid grid-2">
          <div class="panel">
            <div class="panel-title"><h2>功德簿</h2><span>${(data.list || []).length} 位</span></div>
            <div class="list">
              ${(data.list || []).map((s) => `
                <div class="list-item">
                  <div class="li-main"><div class="li-title">${esc(s.name)}</div>
                  <div class="li-sub">${esc(s.message || '')}</div></div>
                  <div class="li-right gold">¥ ${Number(s.amount).toFixed(2)}</div>
                </div>`).join('') || empty('功德簿上还没有名字')}
            </div>
          </div>
          <div class="panel">
            <div class="panel-title"><h2>随喜功德</h2><span>仅作记录</span></div>
            <form data-form="sponsor" class="form-grid">
              <div><label>道号</label><input name="name" maxlength="30" placeholder="可留空"></div>
              <div><label>金额</label><input name="amount" type="number" step="0.01" min="0.01" required></div>
              <div><label>留言</label><input name="message" maxlength="100"></div>
              <button class="btn btn-primary btn-block" type="submit">记入功德簿</button>
            </form>
            <div class="hint">本页为演示功能，不接入真实支付。</div>
          </div>
        </div>`;
    },
  };

  Actions['form:sponsor'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/sponsors', 'POST', {
      name: form.name.value,
      amount: Number(form.amount.value),
      message: form.message.value,
    });
    toast(data.message, 'ok');
    form.reset();
    render();
  });

  /* =========================================================
     设置 / 杂项
     ========================================================= */
  Views.settings = {
    title: '设置',
    sub: '兑换、成就与 AI 相谈',
    async render() {
      const [settings, achievements, ai, peers, challenges] = await Promise.all([
        api('/api/settings'),
        api('/api/achievements'),
        api('/api/ai/status').catch(() => ({ enabled: false })),
        api('/api/federation/peers').catch(() => ({ list: [] })),
        api('/api/federation/challenges').catch(() => ({ list: [] })),
      ]);
      return `
        <div class="grid grid-2">
          <div class="stack">
            <div class="panel">
              <div class="panel-title"><h2>兑换码</h2></div>
              <form data-form="redeem" class="row">
                <input name="code" class="flex1" placeholder="输入兑换码">
                <button class="btn btn-primary" type="submit">兑换</button>
              </form>
            </div>
            <div class="panel">
              <div class="panel-title"><h2>AI 相谈</h2><span>${ai.enabled ? esc(ai.model || '') : '未启用'}</span></div>
              <div class="small muted">可与本界 AI 问答，聊聊修行、功法与心事。</div>
              <form data-form="ai-chat" class="row mt8">
                <input name="message" class="flex1" placeholder="向 AI 请教…" required>
                <button class="btn btn-primary" type="submit" ${ai.enabled ? '' : 'disabled'}>提问</button>
              </form>
              <div id="ai-reply" class="mt8"></div>
            </div>
            <div class="panel">
              <div class="panel-title"><h2>跨服站点</h2><span>${(peers.list || []).length} 个</span></div>
              <div class="list">
                ${(peers.list || []).map((p) => `
                  <div class="list-item"><div class="li-main"><div class="li-title">${esc(p.name)}</div>
                  <div class="li-sub">${esc(p.base_url)}</div></div>
                  <button class="btn btn-sm" data-act="fed-challenge" data-id="${p.id}" data-name="${esc(p.name)}">切磋</button></div>`).join('') || empty('尚未互联其他站点')}
              </div>
              ${(challenges.list || []).length ? `<div class="divider"></div><div class="small muted">最近跨服切磋 ${challenges.list.length} 场</div>` : ''}
            </div>
            <div class="panel">
              <div class="panel-title"><h2>意见反馈</h2></div>
              <form data-form="feedback" class="form-grid">
                <div><label>内容</label><textarea name="content" required></textarea></div>
                <div><label>联系方式（选填）</label><input name="contact"></div>
                <button class="btn btn-block" type="submit">提交</button>
              </form>
            </div>
          </div>

          <div class="panel">
            <div class="panel-title"><h2>成就</h2><span>${(achievements.list || []).filter((a) => a.progress >= (a.target || 1) && !a.claimed_at).length} 项可领</span></div>
            <div class="list">
              ${(achievements.list || []).map((a) => {
                const target = Number(a.target || 1);
                const done = Number(a.progress) >= target;
                return `<div class="list-item">
                  <div class="li-main"><div class="li-title">${esc(a.name)}</div>
                  <div class="li-sub">${esc(a.desc || a.description || '')} · ${a.progress}/${target}</div>
                  <div class="progress mt8"><i style="width:${pct(a.progress, target)}%"></i></div></div>
                  ${a.claimed_at ? '<span class="badge">已领取</span>' : done
                    ? `<button class="btn btn-sm" data-act="ach-claim" data-id="${a.id}">领取</button>`
                    : `<span class="badge">${Math.floor(pct(a.progress, target))}%</span>`}
                </div>`;
              }).join('') || empty('暂无成就')}
            </div>
          </div>
        </div>`;
    },
  };

  Actions['form:redeem'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/redeem', 'POST', { code: form.code.value.trim() });
    toast(data.message, 'ok');
    form.reset();
    await refreshProfile();
  });

  Actions['form:ai-chat'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const box = document.getElementById('ai-reply');
    if (box) box.innerHTML = '<div class="muted small">推演中…</div>';
    const data = await api('/api/ai/chat', 'POST', { message: form.message.value });
    if (box) box.innerHTML = `<div class="quote">${esc(data.reply)}</div>`;
    form.message.value = '';
  });

  Actions['ach-claim'] = (el) => run(el, async () => {
    const data = await api('/api/achievements/' + el.dataset.id + '/claim', 'POST', {});
    toast(data.message, 'ok');
    await refreshProfile();
    render();
  });

  Actions['fed-challenge'] = (el) => run(el, async () => {
    const defender = window.prompt('要切磋的对方道号', '');
    if (!defender) return;
    const data = await api('/api/federation/challenge', 'POST', {
      peer_id: Number(el.dataset.id),
      defender_name: defender,
    });
    showBattle(data);
  });

  Actions['form:feedback'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/feedback', 'POST', { content: form.content.value, contact: form.contact.value });
    toast(data.message, 'ok');
    form.reset();
  });

  /* =========================================================
     管理后台
     ========================================================= */
  Views.admin = {
    title: '后台',
    sub: '一念之间，万象更新',
    tab: 'dashboard',
    async render() {
      const tab = this.tab || 'dashboard';
      const tabs = [
        ['dashboard', '总览'], ['players', '修士'], ['battles', '战报'], ['announcements', '公告'],
        ['redeem', '兑换码'], ['realms', '秘境'], ['settings', '设置'], ['peers', '跨服'], ['logs', 'AI 日志'],
      ];
      let body = '<div class="empty">加载中…</div>';
      try { body = await adminBody(tab); } catch (e) { body = `<div class="empty">${esc(e.message)}</div>`; }
      return `
        <div class="panel mb14">
          <div class="row">
            ${tabs.map(([k, label]) => `<button class="btn btn-sm ${tab === k ? 'btn-primary' : 'btn-ghost'}" data-act="admin-tab" data-tab="${k}">${label}</button>`).join('')}
          </div>
        </div>
        <div id="admin-body">${body}</div>`;
    },
  };

  Actions['admin-tab'] = (el) => {
    Views.admin.tab = el.dataset.tab;
    render();
  };

  async function adminBody(tab) {
    switch (tab) {
      case 'dashboard': {
        const d = await api('/api/admin/dashboard');
        return `<div class="grid grid-4">
          ${[['用户', d.users], ['修士', d.cultivators], ['战报', d.battles], ['今日活跃', d.online_today],
             ['邮件', d.mails], ['功德', Number(d.sponsors).toFixed(2)], ['AI 调用', d.ai_calls]].map(([k, v]) => `
            <div class="panel"><div class="stat-cell" style="border:none;background:none">
              <div class="k">${k}</div><div class="v">${fmt(v)}</div></div></div>`).join('')}
        </div>
        <div class="panel mt14">
          <div class="panel-title"><h2>最近战报</h2></div>
          <div class="list">${(d.recent_battles || []).map((b) => `
            <div class="list-item"><div class="li-main"><div class="li-title">${esc(b.attacker_name)} vs ${esc(b.defender_name)}</div>
            <div class="li-sub">${esc(b.type)} · ${esc(b.created_at || '')}</div></div></div>`).join('') || empty('暂无战报')}</div>
        </div>`;
      }
      case 'players': {
        const d = await api('/api/admin/players');
        return `<div class="panel">
          <div class="panel-title"><h2>修士列表</h2><span>${(d.list || []).length} 人</span></div>
          <div class="list">${(d.list || []).map((p) => `
            <div class="list-item">
              <div class="li-main"><div class="li-title">${esc(p.name)} <span class="muted small">#${p.id}</span></div>
              <div class="li-sub">${esc(p.email || '')} · 灵石 ${fmt(p.spirit_stones)} · 胜 ${p.wins}</div></div>
              <button class="btn btn-sm" data-act="admin-edit-player" data-id="${p.id}" data-name="${esc(p.name)}">调整</button>
            </div>`).join('') || empty('还没有修士')}</div>
        </div>`;
      }
      case 'battles': {
        const d = await api('/api/admin/battles');
        return `<div class="panel"><div class="panel-title"><h2>战报</h2></div>
          <div class="list">${(d.list || []).map((b) => `
            <div class="list-item"><div class="li-main"><div class="li-title">${esc(b.attacker_name)} vs ${esc(b.defender_name)}</div>
            <div class="li-sub">${esc(b.type)} · ${esc(b.created_at || '')}</div></div></div>`).join('') || empty('暂无战报')}</div></div>`;
      }
      case 'announcements': {
        const d = await api('/api/admin/announcements');
        return `<div class="panel mb14">
          <div class="panel-title"><h2>发布公告</h2></div>
          <form data-form="admin-announcement" class="form-grid">
            <div><label>标题</label><input name="title" required></div>
            <div><label>内容</label><textarea name="content" required></textarea></div>
            <button class="btn btn-primary btn-block" type="submit">发布</button>
          </form>
        </div>
        <div class="panel"><div class="panel-title"><h2>历史公告</h2></div>
          <div class="list">${(d.list || []).map((a) => `
            <div class="list-item"><div class="li-main"><div class="li-title">${esc(a.title)}</div>
            <div class="li-sub">${esc(a.content)}</div></div>
            <span class="badge ${a.enabled ? 'green' : ''}">${a.enabled ? '显示' : '隐藏'}</span></div>`).join('') || empty('暂无公告')}</div></div>`;
      }
      case 'redeem': {
        const d = await api('/api/admin/redeem-codes');
        return `<div class="panel mb14">
          <div class="panel-title"><h2>创建兑换码</h2></div>
          <form data-form="admin-redeem" class="form-grid">
            <div class="form-row">
              <div><label>兑换码（留空自动生成）</label><input name="code"></div>
              <div><label>可用次数</label><input name="max_uses" type="number" value="1" min="1"></div>
            </div>
            <div><label>奖励 JSON</label><input name="rewards" value='{"stones":500,"exp":1000}'></div>
            <button class="btn btn-primary btn-block" type="submit">创建</button>
          </form>
        </div>
        <div class="panel"><div class="panel-title"><h2>兑换码</h2></div>
          <div class="list">${(d.list || []).map((r) => `
            <div class="list-item"><div class="li-main"><div class="li-title">${esc(r.code)}</div>
            <div class="li-sub">${esc(r.rewards || '')} · 已用 ${r.used_count || 0}/${r.max_uses}</div></div>
            <span class="badge">${r.enabled ? '启用' : '停用'}</span></div>`).join('') || empty('暂无兑换码')}</div></div>`;
      }
      case 'realms': {
        const d = await api('/api/admin/secret-realms');
        return `<div class="panel"><div class="panel-title"><h2>秘境配置</h2><span>可在数据库中直接调整</span></div>
          <div class="list">${(d.list || []).map((r) => `
            <div class="list-item"><div class="li-main"><div class="li-title">${esc(r.name)}（${esc(r.code)}）</div>
            <div class="li-sub">需求 ${r.level_req} 层 · 冷却 ${r.cooldown_hours} 时辰</div></div>
            <span class="badge ${r.enabled ? 'green' : ''}">${r.enabled ? '开放' : '关闭'}</span></div>`).join('') || empty('暂无秘境')}</div>
          <div class="hint mt14">如需新增或修改秘境，可直接编辑 <code>dy_secret_realms</code> 表的 guards / boss / rewards JSON 字段。</div>
        </div>`;
      }
      case 'settings': {
        const d = await api('/api/admin/settings');
        return `<div class="panel"><div class="panel-title"><h2>站点设置</h2></div>
          <form data-form="admin-settings" class="form-grid">
            ${(Object.entries(d.settings || {})).map(([k, v]) => `
              <div><label>${esc(k)}</label><input name="${esc(k)}" value="${esc(v)}"></div>`).join('')}
            <button class="btn btn-primary btn-block" type="submit">保存设置</button>
          </form></div>`;
      }
      case 'peers': {
        const d = await api('/api/admin/peers');
        return `<div class="panel mb14">
          <div class="panel-title"><h2>添加跨服站点</h2></div>
          <form data-form="admin-peer" class="form-grid">
            <div class="form-row">
              <div><label>站点名</label><input name="name" required></div>
              <div><label>地址</label><input name="base_url" placeholder="https://other.example.com" required></div>
            </div>
            <div><label>共享密钥</label><input name="shared_key" required></div>
            <button class="btn btn-primary btn-block" type="submit">保存</button>
          </form>
        </div>
        <div class="panel"><div class="panel-title"><h2>已互联站点</h2></div>
          <div class="list">${(d.list || []).map((p) => `
            <div class="list-item"><div class="li-main"><div class="li-title">${esc(p.name)}</div>
            <div class="li-sub">${esc(p.base_url)}</div></div>
            <span class="badge ${p.enabled ? 'green' : ''}">${p.enabled ? '启用' : '停用'}</span></div>`).join('') || empty('尚未互联站点')}</div></div>`;
      }
      case 'logs': {
        const d = await api('/api/admin/ai-logs');
        return `<div class="panel"><div class="panel-title"><h2>AI 调用日志</h2><span>共 ${d.total || 0} 条</span></div>
          <div class="list">${(d.list || []).map((l) => `
            <div class="list-item"><div class="li-main"><div class="li-title">${esc(l.kind || l.type || '')}</div>
            <div class="li-sub">${esc((l.prompt || '').slice(0, 80))} · ${esc(l.created_at || '')}</div></div></div>`).join('') || empty('暂无日志')}</div></div>`;
      }
      default:
        return empty('未知页面');
    }
  }

  Actions['admin-edit-player'] = (el) => {
    modal(`
      <button class="modal-close">×</button>
      <h3>调整「${esc(el.dataset.name)}」</h3>
      <div class="modal-body">
        <form data-form="admin-player" class="form-grid">
          <input type="hidden" name="id" value="${el.dataset.id}">
          <div class="form-row">
            <div><label>境界（0-8）</label><input name="realm" type="number" min="0" max="8"></div>
            <div><label>阶段（0-3）</label><input name="stage" type="number" min="0" max="3"></div>
          </div>
          <div><label>灵石</label><input name="spirit_stones" type="number" min="0"></div>
          <div><label>修为</label><input name="exp" type="number" min="0"></div>
          <button class="btn btn-primary btn-block" type="submit">保存</button>
        </form>
      </div>`);
  };

  Actions['form:admin-player'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const body = { id: Number(form.id.value) };
    ['realm', 'stage', 'spirit_stones', 'exp'].forEach((k) => {
      if (form[k].value !== '') body[k] = Number(form[k].value);
    });
    const data = await api('/api/admin/players/' + body.id, 'POST', body);
    toast(data.message, 'ok');
    closeModal();
    render();
  });

  Actions['form:admin-announcement'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/admin/announcements', 'POST', { title: form.title.value, content: form.content.value });
    toast(data.message, 'ok');
    render();
  });

  Actions['form:admin-redeem'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    let rewards = form.rewards.value;
    try { rewards = JSON.parse(rewards); } catch (e) { /* 保持字符串 */ }
    const data = await api('/api/admin/redeem-codes', 'POST', {
      code: form.code.value,
      max_uses: Number(form.max_uses.value),
      rewards,
    });
    toast(data.message, 'ok');
    render();
  });

  Actions['form:admin-settings'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const settings = {};
    Array.from(form.querySelectorAll('input[name]')).forEach((input) => {
      settings[input.name] = input.value;
    });
    const data = await api('/api/admin/settings', 'POST', { settings });
    toast(data.message, 'ok');
  });

  Actions['form:admin-peer'] = (form) => run(form.querySelector('button[type=submit]'), async () => {
    const data = await api('/api/admin/peers', 'POST', {
      name: form.name.value,
      base_url: form.base_url.value,
      shared_key: form.shared_key.value,
    });
    toast(data.message, 'ok');
    render();
  });
})();
