/* =========================================================
   域魔修道·XZ · PHP 版  第二期页面
   修行进阶 / 世界 / 围猎 / 百艺
   ========================================================= */
(function () {
  'use strict';

  const {
    api, toast, modal, navigate, render, refreshProfile, showBattle, esc, fmt, pct, run, Views, Actions,
  } = window.App;

  const empty = (text) => `<div class="empty">${esc(text || '空空如也')}</div>`;
  const bar = (label, value, max, cls) => `
    <div class="bar-block">
      <div class="bar-label"><span>${esc(label)}</span><span>${fmt(value)} / ${fmt(max)}</span></div>
      <div class="bar ${cls || ''}"><i style="width:${pct(value, max)}%"></i></div>
    </div>`;
  const panel = (title, right, body, cls) => `
    <div class="panel ${cls || ''}">
      <div class="panel-title"><h2>${esc(title)}</h2><span>${right || ''}</span></div>
      ${body}
    </div>`;
  const kv = (k, v) => `<div class="kv"><span class="k">${esc(k)}</span><span class="v">${v}</span></div>`;
  const after = async (data, refresh) => {
    toast(data.message || '完成', 'ok');
    if (refresh !== false) await refreshProfile().catch(() => {});
    render();
  };

  /* =========================================================
     修行进阶
     ========================================================= */
  Views.training = {
    title: '修行',
    sub: '炼体养气，顿悟抽丝',
    async render() {
      const [st, body, insights] = await Promise.all([
        api('/api/progression/stamina'),
        api('/api/progression/body'),
        api('/api/progression/enlightenments'),
      ]);
      const s = body.status;
      const next = s.next_realm;
      const trackBtn = (t) => `
        <div class="panel">
          <div class="panel-title"><h2>${esc(t.name)}</h2><span>Lv.${t.level}</span></div>
          <div class="small muted">${esc(t.desc)}</div>
          <button class="btn btn-block mt8" data-act="body-train" data-track="${t.key}">淬炼此脉</button>
        </div>`;
      const costRows = Object.entries(st.costs || {}).filter(([, v]) => v > 0).slice(0, 8)
        .map(([k, v]) => kv(k, `${v} 气力`)).join('');

      return `
        ${panel('气力', `每 6 分钟恢复 1 点`, bar('当前气力', st.current, st.max, 'exp') + `<div class="small muted mt8">下次恢复：${Math.ceil((st.next_in || 0) / 60)} 分钟后　可用「聚灵符」快速补充。</div>`, 'mb14')}
        <div class="grid grid-2">
          ${panel('炼体境界', s.realm.label, `
            ${kv('五脉总层数', s.total_level)}
            ${next ? kv('下一重', `${next.label}（需 ${next.total} 层${s.capped ? '，且需先突破至更高境界' : ''}）`) : kv('下一重', '已至道体')}
            ${bar('炼体进度', s.exp, s.exp_needed, 'exp')}
            <div class="small muted mt8">每次淬炼消耗 ${fmt(s.train_cost)} 灵石与 2 气力。</div>`)}
          ${panel('行动消耗', '来自上游 Qi 配置', costRows)}
        </div>
        <h2 class="section-title mt14">五脉</h2>
        <div class="grid grid-2">${s.tracks.map(trackBtn).join('')}</div>
        <h2 class="section-title mt14">洞府杂务</h2>
        <div class="grid grid-2">
          ${panel('悦来客栈', '回满气血真元', `<div class="small muted">按境界计费，住一晚气血与真元尽复。</div><button class="btn btn-block mt8" data-act="inn">住店休息</button>`)}
          ${panel('属性重置', '收回已分配的点', `<div class="small muted">花费 2000 灵石，把分配出去的属性点收回重分。</div><button class="btn btn-block mt8" data-act="reset-attrs">重置属性</button>`)}
          ${panel('洗髓换根', '消耗洗髓丹', `<div class="small muted">服下洗髓丹，随机换得一个不同的灵根。</div><button class="btn btn-block mt8" data-act="marrow-wash">洗髓</button>`)}
          ${panel('命格重塑', '5000 灵石', `<div class="small muted">逆天改命，换一个不同的命格。</div><button class="btn btn-block mt8" data-act="reshape-fate">重塑命格</button>`)}
        </div>
        <h2 class="section-title mt14">顿悟与藏经阁</h2>
        <div class="grid grid-2">
          ${panel('顿悟', '消耗 1 顿悟点', `<div class="small muted">突破境界可得顿悟点。顿悟可领悟新的神通，或永久提升一项属性。</div><button class="btn btn-primary btn-block mt8" data-act="enlighten">静坐顿悟</button>`)}
          ${panel('藏经阁抽取', '600 灵石', `<div class="small muted">在檀香中翻开一卷残页，可能得到神通残卷。</div><button class="btn btn-block mt8" data-act="manual-draw">抽取残卷</button>`)}
        </div>
        <h2 class="section-title mt14">顿悟记录</h2>
        ${(insights.list || []).map((r) => `<div class="kv"><span class="k">${esc(r.created_at)}</span><span class="v">${r.skill_name ? '领悟神通「' + esc(r.skill_name) + '」' : '属性 ' + esc(r.stat) + ' +' + r.amount}</span></div>`).join('') || empty('尚未顿悟')}`;
    },
  };

  Actions['body-train'] = (el) => run(el, async () => {
    const data = await api('/api/progression/body/train', 'POST', { track: el.dataset.track });
    toast(data.message, 'ok');
    await refreshProfile().catch(() => {});
    render();
  });
  Actions['inn'] = (el) => run(el, async () => after(await api('/api/progression/inn', 'POST', {})));
  Actions['reset-attrs'] = (el) => run(el, async () => after(await api('/api/progression/reset-attributes', 'POST', {})));
  Actions['marrow-wash'] = (el) => run(el, async () => after(await api('/api/progression/marrow-wash', 'POST', {})));
  Actions['reshape-fate'] = (el) => run(el, async () => after(await api('/api/progression/reshape-fate', 'POST', {})));
  Actions['manual-draw'] = (el) => run(el, async () => after(await api('/api/progression/manual-draw', 'POST', {})));
  Actions['enlighten'] = (el) => run(el, async () => {
    const data = await api('/api/progression/enlighten', 'POST', {});
    modal(`<button class="modal-close">×</button><h3>顿悟</h3>
      <div class="modal-body"><div class="quote">${esc(data.message)}</div></div>
      <div class="modal-foot"><button class="btn btn-primary" data-act="close-modal">收下</button></div>`);
  });

  /* =========================================================
     世界：主线 / 传闻 / 地图
     ========================================================= */
  Views.world = {
    title: '世界',
    sub: '一纸山河，万界传闻',
    async render() {
      const [story, rumors, map] = await Promise.all([
        api('/api/story'), api('/api/rumors'), api('/api/world/areas'),
      ]);
      const objName = { cultivate: '打坐', battle: '野外战胜', alchemy: '炼丹', join_sect: '拜入宗门', tower: '镇妖塔层数', realm: '境界等级', enemy: '剧情战' };
      return `
        ${panel('主线 · ' + (story.chapters.find((c) => c.state === 'current') || {}).title || '已完结', `第 ${Math.min(story.current, story.total)} / ${story.total} 章`,
          (story.chapters || []).map((c) => `
            <div class="panel" style="margin-bottom:8px">
              <div class="panel-title"><h2>第 ${c.id} 章 · ${c.state === 'locked' ? '？？？' : esc(c.title)}</h2><span>${esc(c.act)}</span></div>
              ${c.state === 'locked' ? '' : `
                <div class="small muted">${esc(c.text)}</div>
                <div class="mt8 small">目标：${esc(objName[c.objective] || c.objective)} ${c.progress}/${c.target}</div>
                ${bar('进度', c.progress, c.target, 'exp')}
                ${c.can_claim
                  ? `<button class="btn btn-primary btn-block mt8" data-act="story-claim" data-id="${c.id}">领取章节奖励（修为 ${fmt(c.reward_exp)} · 灵石 ${fmt(c.reward_stones)}）</button>`
                  : (c.objective === 'enemy' && c.state === 'current'
                    ? `<button class="btn btn-block mt8" data-act="story-fight" data-id="${c.id}">迎战 ${esc(c.enemy_name || '对手')}</button>`
                    : `<div class="small muted mt8">${c.state === 'done' ? '已完成' : '尚未达成目标'}</div>`)}`
              }
            </div>`).join(''))}
        <div class="grid grid-2 mt14">
          ${panel('世界传闻', '由本界发生的事生成', `<div style="max-height:360px;overflow:auto">${(rumors.list || []).map((r) => `<div class="kv"><span class="k">${esc((r.created_at || '').slice(5, 16))}</span><span class="v">${esc(r.content)}</span></div>`).join('') || empty('风平浪静')}</div>`)}
          ${panel('地图', '传送消耗灵石', (map.areas || []).map((a) => `
            <div class="kv"><span class="k">${a.current ? '◉ ' : ''}${esc(a.name)}（建议 ${a.level} 级）</span>
              <span class="v">${a.current ? '所在' : (a.unlocked ? `<button class="btn btn-sm" data-act="transfer" data-area="${a.code}">${a.cost} 灵石</button>` : '未解锁')}</span></div>
            <div class="small muted" style="margin:-6px 0 6px">${esc(a.desc)}</div>`).join(''))}
        </div>`;
    },
  };

  Actions['story-fight'] = (el) => run(el, async () => {
    const data = await api('/api/story/' + el.dataset.id + '/fight', 'POST', {});
    showBattle(data);
  });
  Actions['story-claim'] = (el) => run(el, async () => {
    const data = await api('/api/story/' + el.dataset.id + '/claim', 'POST', {});
    modal(`<button class="modal-close">×</button><h3>章节完结</h3>
      <div class="modal-body"><div class="quote">${esc(data.message)}</div>
      <div class="small mt8">修为 +${fmt(data.exp)}　灵石 +${fmt(data.stones)}${(data.items || []).length ? '　物品 ×' + data.items.length : ''}</div></div>
      <div class="modal-foot"><button class="btn btn-primary" data-act="close-modal">收下</button></div>`);
  });
  Actions['transfer'] = (el) => run(el, async () => after(await api('/api/world/transfer', 'POST', { area: el.dataset.area })));

  /* =========================================================
     围猎 / 魔潮 / 组队
     ========================================================= */
  Views.hunt = {
    title: '围猎',
    sub: '妖王现世，合力讨之',
    async render() {
      const [hunts, invasion, party] = await Promise.all([
        api('/api/hunts'), api('/api/invasion'), api('/api/parties/mine'),
      ]);
      return `
        ${panel('我的队伍', party.party ? `${party.party.members.length} / ${party.party.max_members} 人` : '未组队', `
          ${party.party
            ? `<div class="small">${esc(party.party.name)} · ${esc(party.party.purpose)} · 队长 ${esc(party.party.leader_name || '')}</div>
               <div class="tag-row mt8">${party.party.members.map((m) => `<span class="badge">${esc(m.name)}</span>`).join('')}</div>
               <button class="btn btn-block mt8" data-act="party-leave">离开队伍</button>`
            : `<div class="small muted">组队后每多一名队友，围猎与除魔时攻防与气血 +5%。</div>
               <div class="row mt8"><input class="input flex1" id="party-name" placeholder="队伍名（可留空）"><button class="btn btn-primary" data-act="party-create">组建</button></div>`}
          <button class="btn btn-block mt8" data-act="party-list">查看招募中的队伍</button>`, 'mb14')}
        <h2 class="section-title">围猎妖王　今日剩余 ${hunts.attacks_left} 次</h2>
        ${(hunts.list || []).map((b) => panel(b.name, `${b.element}行 · ${b.level} 级`, `
          <div class="small muted">${esc(b.hint)}</div>
          ${bar('妖王气血', b.hp, b.hp_max, b.defeated ? '' : 'hp')}
          <div class="row small mt8"><span>已参与 ${b.participants} 人</span><span>我的伤害 ${fmt(b.my_damage)}</span></div>
          <button class="btn btn-primary btn-block mt8" data-act="hunt-attack" data-id="${b.id}" ${b.defeated || b.level_locked ? 'disabled' : ''}>${b.defeated ? '已被讨伐' : (b.level_locked ? '修为不足（需接近 ' + b.level + ' 级）' : '出手（10 气力）')}</button>`)).join('') || empty('暂无妖王')}
        <h2 class="section-title mt14">魔潮入侵</h2>
        ${panel(invasion.name || '魔潮', `第 ${invasion.wave} 波`, `
          ${bar('本波击杀', invasion.wave_kills, invasion.wave_goal, 'exp')}
          <div class="row small mt8"><span>累计击杀 ${invasion.total_kills}</span><span>我的贡献 ${(invasion.my || {}).contribution || 0}</span></div>
          <button class="btn btn-primary btn-block mt8" data-act="exorcise">出关除魔（40 气力）</button>
          <div class="mt8 small">${(invasion.board || []).map((r, i) => `<div>${i + 1}. ${esc(r.name)}　贡献 ${r.contribution}</div>`).join('')}</div>`)}`;
    },
  };

  Actions['hunt-attack'] = (el) => run(el, async () => {
    const data = await api('/api/hunts/' + el.dataset.id + '/attack', 'POST', {});
    showBattle(Object.assign({}, data, { result: data.result }));
    setTimeout(() => { if (data.defeated) toast(data.message, 'ok'); }, 100);
  });
  Actions['exorcise'] = (el) => run(el, async () => {
    const data = await api('/api/invasion/exorcise', 'POST', {});
    showBattle(data);
  });
  Actions['party-create'] = (el) => run(el, async () => {
    const name = (document.getElementById('party-name') || {}).value || '';
    const data = await api('/api/parties', 'POST', { name, purpose: 'hunt' });
    after(data);
  });
  Actions['party-leave'] = (el) => run(el, async () => after(await api('/api/parties/leave', 'POST', {})));
  Actions['party-list'] = () => run(null, async () => {
    const data = await api('/api/parties');
    modal(`<button class="modal-close">×</button><h3>招募中的队伍</h3>
      <div class="modal-body">${(data.list || []).map((p) => `<div class="kv"><span class="k">${esc(p.name)} · ${p.members.length}/${p.max_members}</span><span class="v"><button class="btn btn-sm" data-act="party-join" data-id="${p.id}">加入</button></span></div>`).join('') || empty('没有队伍在招人')}</div>
      <div class="modal-foot"><button class="btn" data-act="close-modal">关闭</button></div>`);
  });
  Actions['party-join'] = (el) => run(el, async () => after(await api('/api/parties/' + el.dataset.id + '/join', 'POST', {})));

  /* =========================================================
     百艺：大赛 / 押注 / 铭刻 / 图鉴 / 百晓 / 云游商人
     ========================================================= */
  Views.arts = {
    title: '百艺',
    sub: '丹会押注，铭刻图鉴',
    async render() {
      const [contest, bets, mats, inv, library, wanderer] = await Promise.all([
        api('/api/alchemy-contest'), api('/api/bet-battles'), api('/api/inscriptions/materials'),
        api('/api/cultivator/inventory'), api('/api/library'), api('/api/wanderer'),
      ]);
      const gear = (inv.items || []).filter((it) => ['weapon', 'armor', 'accessory'].includes(it.type));
      return `
        <div class="grid grid-2">
          ${panel(contest.title || '炼丹大会', contest.status === 'judged' ? '已评奖' : '今日开放', `
            <div class="small muted">赛题：${esc((contest.formula || {}).name || '')}。提交一枚赛题丹药，按丹药品质、熟练度与运气评分。</div>
            ${contest.mine ? `<div class="mt8 small">我的作品：${esc(contest.mine.quality)}　评分 ${contest.mine.score}</div>` : `<button class="btn btn-primary btn-block mt8" data-act="contest-submit">提交作品（1 气力）</button>`}
            <div class="mt8 small">${(contest.board || []).slice(0, 8).map((r, i) => `<div>${i + 1}. ${esc(r.name)}　${esc(r.quality)}　${r.score}</div>`).join('') || '暂无人参赛'}</div>`)}
          ${panel('押注战', '围观切磋，押中瓜分奖池', `
            ${(bets.list || []).map((b) => {
              const settled = b.settled === 1 || b.settled === true;
              const winner = settled && b.result ? (b.result.victory ? b.red_name : b.blue_name) : '';
              return `<div class="panel" style="margin-bottom:8px">
                <div class="panel-title"><h2>${esc(b.red_name)} 对 ${esc(b.blue_name)}</h2><span>${settled ? '已结束 · ' + esc(winner) + ' 胜' : '押注中'}</span></div>
                <div class="small">奖池：红方 ${fmt(b.pool.red)}　蓝方 ${fmt(b.pool.blue)}　赔率 ${b.odds.red} / ${b.odds.blue}</div>
                ${b.my_bet ? `<div class="small mt8">我押了 ${b.my_bet.side === 'red' ? '红方' : '蓝方'} ${fmt(b.my_bet.amount)} 灵石${b.my_bet.settled == 1 ? '，返还 ' + fmt(b.my_bet.payout) : ''}</div>` : (settled ? '' : `
                  <div class="row mt8">
                    <button class="btn btn-sm flex1" data-act="bet" data-id="${b.id}" data-side="red">押红方</button>
                    <button class="btn btn-sm flex1" data-act="bet" data-id="${b.id}" data-side="blue">押蓝方</button>
                  </div>`)}
              </div>`;
            }).join('') || empty('暂无战局')}`)}
        </div>
        <h2 class="section-title mt14">铭刻</h2>
        ${panel('为装备附加词条', '第 n 次需 100×n 份', `
          <div class="small muted">材料按品质与类型折算份数：${(mats.list || []).slice(0, 6).map((m) => `${esc(m.name)} ${m.shares}/份`).join('、') || '背包中暂无材料'}。</div>
          <div class="row mt8">
            <select class="input flex1" id="inscribe-gear">${gear.map((g) => `<option value="${g.id}">${esc(g.item_name || g.name)}${g.slot ? '（已装备）' : ''}</option>`).join('') || '<option value="">无可铭刻装备</option>'}</select>
            <select class="input flex1" id="inscribe-mat">${(mats.list || []).map((m) => `<option value="${m.item_id}">${esc(m.name)} ×${m.quantity}</option>`).join('') || '<option value="">无材料</option>'}</select>
          </div>
          <button class="btn btn-primary btn-block mt8" data-act="inscribe">开始铭刻（1 气力）</button>`)}
        <div class="grid grid-2 mt14">
          ${panel('材料图鉴', `${library.discovered} / ${library.total} 种`, `
            ${(library.list || []).map((r) => `<div class="kv"><span class="k">${esc(r.name)} <span class="badge">${esc(r.quality)}</span></span>
              <span class="v">${r.identified ? '已鉴定' : `<button class="btn btn-sm" data-act="identify" data-id="${r.item_id}">鉴定（1 气力）</button>`}</span></div>`).join('') || empty('还没有收集到材料')}`)}
          ${panel('云游商人', '只在今日停留', `
            ${wanderer.arrived ? (wanderer.goods || []).map((g) => `<div class="kv"><span class="k">${esc(g.name)} <span class="badge">${esc(g.quality)}</span> <span class="small muted">余 ${g.stock}</span></span>
              <span class="v"><button class="btn btn-sm" data-act="wanderer-buy" data-id="${g.id}">${fmt(g.price)} 灵石</button></span></div>`).join('') : empty('商人今日没来')}`)}
        </div>
        <h2 class="section-title mt14">百晓</h2>
        ${panel('万界百科', '条目取自上游内容', `
          <div class="tag-row" id="baixiao-tabs">${['term', 'place', 'item', 'sect', 'beast', 'enemy'].map((c, i) => `<span class="badge ${i === 0 ? 'green' : ''}" data-act="baixiao-tab" data-cat="${c}">${{ term: '术语', place: '地点', item: '物品', sect: '宗门', beast: '妖兽', enemy: '妖王' }[c]}</span>`).join('')}</div>
          <div id="baixiao-body" class="mt8 small">点击上方分类查看。</div>`)}`;
    },
  };

  Actions['contest-submit'] = (el) => run(el, async () => after(await api('/api/alchemy-contest/submit', 'POST', {})));
  Actions['bet'] = (el) => run(el, async () => {
    const amount = Number(prompt('押多少灵石？（10 ~ 10000）', '100')) || 100;
    const data = await api('/api/bet-battles/bet', 'POST', { battle_id: Number(el.dataset.id), side: el.dataset.side, amount });
    after(data);
  });
  Actions['inscribe'] = (el) => run(el, async () => {
    const invId = Number((document.getElementById('inscribe-gear') || {}).value || 0);
    const matId = Number((document.getElementById('inscribe-mat') || {}).value || 0);
    const data = await api('/api/inscriptions', 'POST', { inventory_id: invId, material_item_id: matId });
    toast(data.message, 'ok');
    render();
  });
  Actions['identify'] = (el) => run(el, async () => after(await api('/api/library/identify', 'POST', { item_id: Number(el.dataset.id) })));
  Actions['wanderer-buy'] = (el) => run(el, async () => after(await api('/api/wanderer/' + el.dataset.id + '/buy', 'POST', { quantity: 1 })));
  Actions['baixiao-tab'] = (el) => run(el, async () => {
    const cat = el.dataset.cat;
    document.querySelectorAll('#baixiao-tabs .badge').forEach((b) => b.classList.toggle('green', b.dataset.cat === cat));
    const data = await api('/api/baixiao?category=' + cat);
    const box = document.getElementById('baixiao-body');
    if (box) box.innerHTML = (data.list || []).map((e) => `<div class="panel" style="margin-bottom:6px"><div class="panel-title"><h2>${esc(e.title)}</h2><span>${esc(e.summary || '')}</span></div><div class="small">${esc(e.content || '')}</div></div>`).join('') || empty('暂无条目');
  });
})();
