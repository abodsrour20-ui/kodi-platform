/* ألعاب «العب وتعلّم» لمنصة كودي — منقولة كما هي من التصميم المعتمد KODI.html.
   9 ألعاب (لعبة لكل مستوى من المسارات الثلاثة)، تعمل بالكامل في المتصفح
   دون أي اتصال بالخادم ولا تخزين للنتائج — النجوم للمتعة والتثبيت فقط.
   لا يوجد أي تتبّع لدائرة مؤشر (cursor follower) هنا ولا في أي مكان آخر. */
function escHtml(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

/* ================= العناصر المرئية للألعاب (SVG مضمّن، بلا أصول خارجية) =================
   كل جولة تعرض عنصرًا مرئيًا: روبوت كودي تميمةً، وأشكالًا ملوّنة حقيقية
   في لعبة النمط، وشبكة يتحرك فيها الروبوت في لعبة الكنز، ومسارًا مرقّمًا
   للخطوات المختارة في ألعاب الترتيب، وأيقونات سيناريو في ألعاب الشروط،
   وطرفيةً مع الروبوت في ألعاب الكود. بيانات الأسئلة والإجابات والشروح
   لم تُمسّ إطلاقًا — هذا القسم عرضٌ فقط. */
function robotSvg(size){
  size = size || 48;
  return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 64 64" role="img" aria-label="روبوت كودي">'
    + '<line x1="32" y1="6" x2="32" y2="13" stroke="#0F766E" stroke-width="3" stroke-linecap="round"/>'
    + '<circle cx="32" cy="5" r="3.5" fill="#F59E0B"/>'
    + '<rect x="12" y="13" width="40" height="26" rx="9" fill="#0F766E"/>'
    + '<circle cx="24" cy="25" r="5.5" fill="#fff"/><circle cx="24" cy="25" r="2.5" fill="#0F2A2E"/>'
    + '<circle cx="40" cy="25" r="5.5" fill="#fff"/><circle cx="40" cy="25" r="2.5" fill="#0F2A2E"/>'
    + '<path d="M25 32 Q32 37 39 32" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round"/>'
    + '<rect x="7" y="21" width="5" height="10" rx="2.5" fill="#14B8A6"/>'
    + '<rect x="52" y="21" width="5" height="10" rx="2.5" fill="#14B8A6"/>'
    + '<rect x="19" y="41" width="26" height="15" rx="6" fill="#14B8A6"/>'
    + '<circle cx="32" cy="48.5" r="3.5" fill="#F59E0B"/>'
    + '</svg>';
}
function treasureSvg(size){
  size = size || 44;
  return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 48 48" role="img" aria-label="كنز">'
    + '<path d="M8 22 A16 13 0 0 1 40 22 Z" fill="#D97706"/>'
    + '<rect x="6" y="21" width="36" height="19" rx="4" fill="#B45309"/>'
    + '<rect x="21" y="21" width="6" height="19" fill="#FBBF24"/>'
    + '<rect x="19" y="17" width="10" height="8" rx="2" fill="#F59E0B"/>'
    + '<circle cx="24" cy="21" r="2" fill="#78350F"/>'
    + '</svg>';
}
function shapeSvg(shape, color, size){
  size = size || 44;
  var open = '<svg width="' + size + '" height="' + size + '" viewBox="0 0 48 48" aria-hidden="true">';
  if(shape === 'square') return open + '<rect x="7" y="7" width="34" height="34" rx="8" fill="' + color + '"/></svg>';
  if(shape === 'triangle') return open + '<polygon points="24,6 43,42 5,42" fill="' + color + '"/></svg>';
  return open + '<circle cx="24" cy="24" r="18" fill="' + color + '"/></svg>';
}
/* تسلسل النمط وأشكال خياراته — مشتق من نصوص أسئلة PATTERN79 كما هي،
   لعرضها أشكالًا ملوّنة حقيقية بدل كلمات. */
var PATTERN_SEQUENCES = [
  [{shape:'circle', color:'#EF4444'}, {shape:'circle', color:'#3B82F6'}, {shape:'circle', color:'#EF4444'}, {shape:'circle', color:'#3B82F6'}, {shape:'circle', color:'#EF4444'}],
  [{shape:'circle', color:'#22C55E'}, {shape:'circle', color:'#EAB308'}, {shape:'circle', color:'#22C55E'}, {shape:'circle', color:'#EAB308'}],
  [{shape:'square', color:'#0D9488'}, {shape:'triangle', color:'#0D9488'}, {shape:'square', color:'#0D9488'}, {shape:'triangle', color:'#0D9488'}]
];
var PATTERN_OPTIONS = [
  [{shape:'circle', color:'#3B82F6'}, {shape:'circle', color:'#EF4444'}, {shape:'circle', color:'#22C55E'}],
  [{shape:'circle', color:'#22C55E'}, {shape:'circle', color:'#EAB308'}, {shape:'circle', color:'#EF4444'}],
  [{shape:'circle', color:'#0D9488'}, {shape:'triangle', color:'#0D9488'}, {shape:'square', color:'#0D9488'}]
];
function patternSequenceHtml(idx){
  var seq = PATTERN_SEQUENCES[idx] || [];
  var h = '<div class="mt-3 flex flex-wrap items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-slate-50 px-3 py-3" role="group" aria-label="تسلسل النمط">';
  seq.forEach(function(s){
    h += '<span class="flex h-12 w-12 items-center justify-center rounded-xl border border-slate-200 bg-white shadow-sm">' + shapeSvg(s.shape, s.color, 36) + '</span>';
  });
  h += '<span class="flex h-12 w-12 items-center justify-center rounded-xl border-2 border-dashed border-amber-400 bg-amber-50 text-2xl font-black text-amber-600">؟</span></div>';
  return h;
}
/* أيقونات سيناريو ألعاب الشروط: مظلة للمطر، قطرة ماء للعطش، مصباح للظلام. */
function scenarioSvg(idx){
  if(idx === 0) return '<svg width="64" height="64" viewBox="0 0 48 48" role="img" aria-label="مظلة"><path d="M24 5a19 19 0 0 1 19 19H5A19 19 0 0 1 24 5z" fill="#0EA5E9"/><path d="M24 24v13a5 5 0 0 0 10 0" fill="none" stroke="#0F766E" stroke-width="3" stroke-linecap="round"/><line x1="24" y1="5" x2="24" y2="2" stroke="#0F766E" stroke-width="3" stroke-linecap="round"/></svg>';
  if(idx === 1) return '<svg width="64" height="64" viewBox="0 0 48 48" role="img" aria-label="قطرة ماء"><path d="M24 4c6.5 8.5 11 14 11 20a11 11 0 1 1-22 0c0-6 4.5-11.5 11-20z" fill="#38BDF8"/><path d="M18 30a6 6 0 0 0 5 6" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round"/></svg>';
  return '<svg width="64" height="64" viewBox="0 0 48 48" role="img" aria-label="مصباح"><line x1="24" y1="2" x2="24" y2="7" stroke="#F59E0B" stroke-width="3" stroke-linecap="round"/><line x1="8" y1="10" x2="12" y2="14" stroke="#F59E0B" stroke-width="3" stroke-linecap="round"/><line x1="40" y1="10" x2="36" y2="14" stroke="#F59E0B" stroke-width="3" stroke-linecap="round"/><circle cx="24" cy="21" r="11" fill="#FBBF24"/><rect x="21" y="32" width="6" height="7" rx="2" fill="#94A3B8"/><rect x="16" y="39" width="16" height="4" rx="2" fill="#64748B"/></svg>';
}
/* طرفية صغيرة مع الروبوت لألعاب الكود. */
function terminalHtml(id){
  return '<div class="mt-3 flex flex-wrap items-center gap-3 rounded-2xl bg-[#0F2A2E] px-4 py-3">'
    + '<span class="shrink-0">' + robotSvg(40) + '</span>'
    + '<span class="font-bold text-emerald-300 text-sm" dir="ltr">$ ' + (id === 'java1315' ? 'java Main' : 'python') + ' <span class="text-emerald-100">▊</span></span>'
    + '<span class="ms-auto text-xs font-bold text-teal-100">وحدة تحكم كودي</span>'
    + '</div>';
}
/* شبكة لعبة الروبوت والكنز: الروبوت في الخلية رقم picked.length،
   والكنز في الخلية الأخيرة. الاختيار الخاطئ يصفّر picked فيعيد
   الروبوت إلى البداية (السلوك الحالي نفسه). */
function mazeHtml(g){
  var pos = Math.min(g.picked.length, 4);
  var cells = '';
  for(var i = 0; i < 5; i++){
    var inner = '';
    var cellCls = 'maze-cell flex shrink-0 items-center justify-center rounded-2xl border-2 ';
    if(i === 4){
      cellCls += 'border-amber-300 bg-amber-50';
      inner = (pos === 4)
        ? '<span style="position:relative;display:inline-flex">' + treasureSvg(40) + '<span style="position:absolute;left:-10px;bottom:-8px">' + robotSvg(30) + '</span></span>'
        : treasureSvg(42);
    } else {
      cellCls += 'border-slate-200 bg-white';
      if(i === pos){ inner = robotSvg(44); cellCls += ' ring-2 ring-teal-500'; }
    }
    cells += '<div class="' + cellCls + '">' + inner + '</div>';
    if(i < 4) cells += '<span class="shrink-0 text-sm font-black text-slate-300 sm:text-lg" aria-hidden="true">←</span>';
  }
  return '<div class="mt-3 overflow-x-auto rounded-2xl border border-teal-100 bg-teal-50/60 px-3 py-3">'
    + '<div class="flex items-center justify-center gap-1 sm:gap-1.5">' + cells + '</div>'
    + '<p class="mt-2 text-center text-xs font-black text-teal-800">تقدّم الروبوت: ' + g.picked.length + ' من 4 خطوات نحو الكنز</p>'
    + '</div>';
}
/* مسار مرقّم للخطوات المختارة في ألعاب الترتيب. */
function orderPathHtml(g, r){
  var h = '<div class="mt-3 flex flex-wrap items-center gap-1.5" role="group" aria-label="مسار الخطوات المختارة">';
  for(var j = 0; j < r.correct.length; j++){
    var pickedIdx = g.picked[j];
    if(pickedIdx !== undefined){
      h += '<span class="flex items-center gap-1.5 rounded-full border border-emerald-300 bg-mint-light px-3 py-1.5 text-xs font-black text-mint-dark"><span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-700 text-[11px] text-white">' + (j + 1) + '</span>' + escHtml(r.items[pickedIdx]) + '</span>';
    } else {
      h += '<span class="flex items-center gap-1.5 rounded-full border-2 border-dashed border-slate-300 px-3 py-1.5 text-xs font-black text-slate-500"><span class="flex h-5 w-5 items-center justify-center rounded-full bg-slate-200 text-[11px] text-slate-600">' + (j + 1) + '</span>؟</span>';
    }
    if(j < r.correct.length - 1) h += '<span class="text-sm font-black text-slate-300" aria-hidden="true">←</span>';
  }
  return h + '</div>';
}

/* ================= الألعاب التعليمية ================= */
var SEQ79 = [
  {type:'order', q:'رتّب خطوات غسل اليدين بالترتيب الصحيح:', items:['افرك يديك بالصابون','افتح صنبور الماء','اشطف يديك وجفِّفهما','بلّل يديك بالماء'], correct:['افتح صنبور الماء','بلّل يديك بالماء','افرك يديك بالصابون','اشطف يديك وجفِّفهما'], why:'الترتيب الصحيح: نفتح الماء أولًا، ثم نبلّل اليدين، ثم نفرك بالصابون، ثم نشطف ونجفف.'},
  {type:'order', q:'ساعد الروبوت ليصل إلى الكنز — رتّب الأوامر بالترتيب الصحيح:', items:['خذ الكنز','استدر يمينًا','تقدّم خطوتين للأمام','تقدّم خطوة واحدة'], correct:['تقدّم خطوتين للأمام','استدر يمينًا','تقدّم خطوة واحدة','خذ الكنز'], why:'الروبوت ينفذ الأوامر بالترتيب: يتقدم أولًا، ثم يستدير، ثم يتقدم خطوة، ثم يأخذ الكنز.'}
];
var PATTERN79 = [
  {type:'choice', q:'أكمل النمط: دائرة حمراء، دائرة زرقاء، دائرة حمراء، دائرة زرقاء، دائرة حمراء، ثم ماذا؟', opts:['دائرة زرقاء','دائرة حمراء','دائرة خضراء'], correct:0, why:'النمط يتناوب بين الأحمر والأزرق، وبعد الأحمر يأتي الأزرق.'},
  {type:'choice', q:'أكمل النمط: أخضر، أصفر، أخضر، أصفر، ثم ماذا؟', opts:['أخضر','أصفر','أحمر'], correct:0, why:'النمط يتناوب بين الأخضر والأصفر، وبعد الأصفر يأتي الأخضر.'},
  {type:'choice', q:'أكمل النمط: مربع، مثلث، مربع، مثلث، ثم ماذا؟', opts:['دائرة','مثلث','مربع'], correct:2, why:'النمط يتناوب بين المربع والمثلث، وبعد المثلث يأتي المربع.'}
];
var COND79 = [
  {type:'choice', q:'إذا كان الجو ممطرًا، ماذا تفعل قبل الخروج؟', opts:['آخذ مظلة','أرتدي نظارة شمسية','أفتح النافذة'], correct:0, why:'المظلة تحمينا من المطر.'},
  {type:'choice', q:'إذا شعرت بالعطش، ماذا تفعل؟', opts:['أشرب ماءً','أنام','أركض بسرعة'], correct:0, why:'عند العطش نشرب الماء.'},
  {type:'choice', q:'إذا أصبحت الغرفة مظلمة وأردت أن تقرأ، ماذا تفعل؟', opts:['أشعل المصباح','أغمض عينيّ','أصرخ'], correct:0, why:'المصباح يعطينا الضوء لنقرأ.'}
];
var PRINT1012 = [
  {type:'choice', q:'ماذا سيطبع هذا الكود؟', code:'name = "ليان"<br/>print("مرحبًا " + name)', opts:['مرحبًا ليان','ليان مرحبًا','خطأ في الكود'], correct:0, why:'print تجمع النص "مرحبًا " مع قيمة المتغير name فتطبع "مرحبًا ليان".'},
  {type:'choice', q:'ماذا سيطبع هذا الكود؟', code:'x = 4<br/>print(x + 2)', opts:['6','42','4'], correct:0, why:'x تساوي 4، و4 + 2 = 6.'},
  {type:'choice', q:'ماذا سيطبع هذا الكود؟', code:'print(3 * 2)', opts:['6','32','5'], correct:0, why:'العلامة * تعني الضرب: 3 × 2 = 6.'}
];
var IF1012 = [
  {type:'choice', q:'ماذا سيطبع هذا الكود؟', code:'x = 12<br/>if x &gt; 10:<br/>&nbsp;&nbsp;&nbsp;&nbsp;print("كبير")<br/>else:<br/>&nbsp;&nbsp;&nbsp;&nbsp;print("صغير")', opts:['كبير','صغير','خطأ في الكود'], correct:0, why:'12 أكبر من 10، فيتحقق الشرط ويُنفَّذ فرع if.'},
  {type:'choice', q:'ماذا سيطبع هذا الكود؟', code:'x = 3<br/>if x &gt; 10:<br/>&nbsp;&nbsp;&nbsp;&nbsp;print("كبير")<br/>else:<br/>&nbsp;&nbsp;&nbsp;&nbsp;print("صغير")', opts:['كبير','صغير','خطأ في الكود'], correct:1, why:'3 ليست أكبر من 10، فلا يتحقق الشرط ويُنفَّذ فرع else.'},
  {type:'choice', q:'ماذا سيطبع هذا الكود؟', code:'score = 80<br/>if score &gt;= 80:<br/>&nbsp;&nbsp;&nbsp;&nbsp;print("ناجح")<br/>else:<br/>&nbsp;&nbsp;&nbsp;&nbsp;print("راسب")', opts:['ناجح','راسب','خطأ في الكود'], correct:0, why:'80 تساوي 80، والشرط &gt;= يعني "أكبر من أو يساوي"، فيتحقق.'}
];
var LOOPS1012 = [
  {type:'choice', q:'كم مرة تتكرر هذه الحلقة؟', code:'for i in range(4):<br/>&nbsp;&nbsp;&nbsp;&nbsp;print(i)', opts:['4 مرات','3 مرات','5 مرات'], correct:0, why:'range(4) تعطي الأعداد 0 و1 و2 و3 — أي 4 مرات.'},
  {type:'choice', q:'كم مرة تدور حلقة while هذه؟', code:'count = 0<br/>while count &lt; 5:<br/>&nbsp;&nbsp;&nbsp;&nbsp;count = count + 1', opts:['5 مرات','4 مرات','لا تتوقف أبدًا'], correct:0, why:'تبدأ count من 0 وتتوقف عند 5، فتدور 5 مرات.'},
  {type:'choice', q:'ما آخر رقم يُطبع؟', code:'for i in range(2, 6):<br/>&nbsp;&nbsp;&nbsp;&nbsp;print(i)', opts:['6','5','4'], correct:1, why:'range(2, 6) تعطي 2 و3 و4 و5 — آخر رقم هو 5.'}
];
var LISTS1315 = [
  {type:'choice', q:'أكمل الدالة لتضاعف العدد (تضربه في 2):', code:'def double(n):<br/>&nbsp;&nbsp;&nbsp;&nbsp;return n * ___', opts:['2','n + 2','n - 2'], correct:0, why:'المضاعفة تعني الضرب في 2.'},
  {type:'order', q:'رتّب عناصر القائمة تصاعديًا (من الأصغر إلى الأكبر):', items:['3','1','2'], correct:['1','2','3'], why:'الترتيب التصاعدي: 1 ثم 2 ثم 3.'},
  {type:'choice', q:'ماذا يطبع هذا الكود؟', code:'fruits = ["تفاح", "موز", "عنب"]<br/>print(len(fruits))', opts:['3','2','تفاح'], correct:0, why:'len تحسب عدد عناصر القائمة: 3 عناصر.'}
];
var ALGO1315 = [
  {type:'order', q:'رتّب خطوات حل أي مشكلة برمجية بالترتيب الصحيح:', items:['اكتب الكود','افهم المشكلة','اختبر وصحّح','قسّمها إلى خطوات صغيرة'], correct:['افهم المشكلة','قسّمها إلى خطوات صغيرة','اكتب الكود','اختبر وصحّح'], why:'نفهم المشكلة أولًا، ثم نقسمها، ثم نكتب الكود، ثم نختبر ونصحح.'},
  {type:'order', q:'رتّب خطوات بناء لعبة بسيطة بالترتيب الصحيح:', items:['ارسم الشخصية','اختبر اللعبة','حدّد فكرة اللعبة','اكتب كود الحركة'], correct:['حدّد فكرة اللعبة','ارسم الشخصية','اكتب كود الحركة','اختبر اللعبة'], why:'نبدأ بالفكرة، ثم نرسم، ثم نكتب الكود، ثم نختبر.'}
];
var JAVA1315 = [
  {type:'choice', q:'أين الخطأ في هذا الكود؟', code:'public class Main {<br/>&nbsp;&nbsp;&nbsp;&nbsp;public static void main(String[] args) {<br/>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;System.out.println("أهلًا")<br/>&nbsp;&nbsp;&nbsp;&nbsp;}<br/>}', opts:['ينقص فاصلة منقوطة ; بعد println','اسم الكلاس خاطئ','لا يوجد خطأ'], correct:0, why:'كل جملة في Java يجب أن تنتهي بفاصلة منقوطة ;'},
  {type:'choice', q:'ما الخطأ في هذا السطر؟', code:'int age = "12";', opts:['النوع int لا يقبل نصًا — يجب كتابة 12 بدون علامتي تنصيص','اسم المتغير خاطئ','لا يوجد خطأ'], correct:0, why:'النوع int يخزن أرقامًا فقط، أما النص فيُخزن في String.'}
];

var GAMES = {};
function gameStars(g){
  var n = g.rounds.length;
  if(g.score === n) return '★★★';
  if(g.score >= Math.ceil(n * 2 / 3)) return '★★☆';
  if(g.score >= 1) return '★☆☆';
  return '☆☆☆';
}
function shuffledChoiceRounds(id, rounds){
  // خلط حتمي لخيارات جولات الاختيار: الصحيحة لا تكون أول خيار
  // دائمًا، والترتيب ثابت عند إعادة التهيئة لنفس اللعبة.
  return rounds.map(function(r, idx){
    if(r.type !== 'choice' || !r.opts) return r;
    var seed = idx + 1;
    for(var i = 0; i < id.length; i++) seed = (seed * 31 + id.charCodeAt(i)) >>> 0;
    var order = r.opts.map(function(_, i){ return i; });
    for(var j = order.length - 1; j > 0; j--){
      seed = (seed * 1103515245 + 12345) >>> 0;
      var k = seed % (j + 1);
      var tmp = order[j]; order[j] = order[k]; order[k] = tmp;
    }
    var copy = Object.assign({}, r);
    copy.opts = order.map(function(i){ return r.opts[i]; });
    copy.correct = order.indexOf(r.correct);
    copy.order = order; /* الشكل المرئي يتبع نفس خلط النص */
    return copy;
  });
}
function initGame(id, rounds){
  GAMES[id] = { rounds:shuffledChoiceRounds(id, rounds), idx:0, score:0, answered:false, chosen:-1, picked:[], wrongMsg:'', lastOk:false };
  renderGame(id);
}
function gameReplay(id){
  var g = GAMES[id]; if(!g) return;
  GAMES[id] = { rounds:g.rounds, idx:0, score:0, answered:false, chosen:-1, picked:[], wrongMsg:'', lastOk:false };
  renderGame(id, 'first');
}
function gameLiveRegion(id, box){
  var live = document.getElementById('game-live-' + id);
  if(!live){
    live = document.createElement('p');
    live.id = 'game-live-' + id;
    live.className = 'sr-only';
    live.setAttribute('aria-live', 'polite');
    box.parentNode.insertBefore(live, box.nextSibling);
  }
  return live;
}
function announceGame(id, box, text){
  var live = gameLiveRegion(id, box);
  live.textContent = '';
  if(text){
    window.requestAnimationFrame(function(){ live.textContent = text; });
  }
}
function renderGame(id, focusTarget){
  var g = GAMES[id];
  var box = document.getElementById('game-' + id);
  if(!box || !g) return;
  gameLiveRegion(id, box);
  if(g.idx >= g.rounds.length){
    var stars = gameStars(g);
    box.innerHTML = '<div class="text-center py-2">'
      + '<div class="flex justify-center">' + robotSvg(64) + '</div>'
      + '<p class="text-4xl tracking-widest text-amber-700" role="img" aria-label="' + (stars.split('★').length - 1) + ' من 3 نجوم">' + stars + '</p>'
      + '<p class="mt-2 font-black text-lg text-[#0F2A2E]">نتيجتك: ' + g.score + ' من ' + g.rounds.length + '</p>'
      + '<p class="mt-1 font-semibold text-slate-500">' + (g.score === g.rounds.length ? 'ممتاز! أتقنت الموضوع بالكامل — أنت بطل حقيقي!' : g.score >= 2 ? 'أحسنت! راجع الجولات وحاول مجددًا لتحصل على 3 نجوم.' : 'بداية طيبة! أعد اللعب وستتحسن نتيجتك.') + '</p>'
      + '<button onclick="gameReplay(\'' + id + '\')" data-game-focus="first" class="mt-4 bg-brand hover:bg-brand-dark text-white font-extrabold px-5 py-2.5 rounded-xl transition">العب مجددًا</button>'
      + '</div>';
    focusGame(box, focusTarget);
    announceGame(id, box, 'نتيجتك: ' + g.score + ' من ' + g.rounds.length + '.');
    return;
  }
  var r = g.rounds[g.idx];
  var feedbackText = '';
  var html = '<div class="flex items-center justify-between gap-3"><span class="text-xs font-extrabold text-brand bg-brand-light px-3 py-1 rounded-full">الجولة ' + (g.idx + 1) + ' من ' + g.rounds.length + '</span><span class="text-xs font-extrabold text-slate-500">النقاط: ' + g.score + '</span></div>';
  html += '<div class="mt-3 flex items-center gap-2"><span class="shrink-0">' + robotSvg(38) + '</span><span class="text-xs font-black text-teal-700">كودي يلعب معك — اختر إجابتك!</span></div>';
  html += '<p class="mt-3 font-black text-[#0F2A2E] leading-relaxed">' + r.q + '</p>';
  if(r.code){ html += '<div class="mt-3 max-w-full overflow-x-auto bg-slate-900 rounded-2xl px-4 py-3 font-mono text-left leading-relaxed" dir="ltr"><code class="text-slate-200">' + r.code + '</code></div>'; html += terminalHtml(id); }
  if(id === 'pattern79'){ html += patternSequenceHtml(g.idx); }
  if(id === 'seq79' && g.idx === 1){ html += mazeHtml(g); }
  if(id === 'cond79'){ html += '<div class="mt-3 flex justify-center"><div class="flex h-24 w-24 items-center justify-center rounded-full bg-sky-50 border border-sky-100">' + scenarioSvg(g.idx) + '</div></div>'; }
  if(r.type === 'order'){
    html += '<p class="mt-3 text-sm font-bold text-slate-500">اضغط العناصر بالترتيب الصحيح:</p>';
    html += orderPathHtml(g, r);
    html += '<div class="mt-2 flex flex-wrap gap-2">';
    r.items.forEach(function(it, i){
      var done = g.picked.indexOf(i) >= 0;
      html += '<button onclick="gameOrder(\'' + id + '\',' + i + ')" ' + ((done || g.answered) ? 'disabled' : '') + ' class="px-4 py-2.5 rounded-xl border-2 font-extrabold text-sm transition ' + (done ? 'bg-mint-light border-emerald-300 text-mint-dark' : 'bg-white border-slate-200 text-slate-700 hover:border-brand') + '">' + escHtml(it) + '</button>';
    });
    html += '</div>';
  } else if(id === 'pattern79'){
    /* خيارات النمط أزرار أشكال ملوّنة حقيقية — لا نصوص. */
    html += '<p class="mt-3 text-sm font-bold text-slate-500">اختر الشكل الذي يكمل النمط:</p><div class="mt-2 flex flex-wrap justify-center gap-3">';
    r.opts.forEach(function(o, i){
      var s = PATTERN_OPTIONS[g.idx][r.order ? r.order[i] : i];
      var cls = 'border-slate-200 bg-white hover:border-brand';
      if(g.answered){
        if(i === r.correct) cls = 'border-emerald-400 bg-mint-light';
        else if(i === g.chosen) cls = 'border-red-300 bg-red-50';
        else cls = 'border-slate-200 bg-white opacity-50';
      }
      html += '<button onclick="gameAnswer(\'' + id + '\',' + i + ')" ' + (g.answered ? 'disabled' : '') + ' aria-label="' + escHtml(o) + '" class="flex h-20 w-20 items-center justify-center rounded-2xl border-2 transition ' + cls + '">' + shapeSvg(s.shape, s.color, 52) + '</button>';
    });
    html += '</div>';
  } else {
    html += '<div class="mt-3 grid gap-2">';
    r.opts.forEach(function(o, i){
      var cls = 'bg-white border-slate-200 text-slate-700 hover:border-brand';
      if(g.answered){
        if(i === r.correct) cls = 'bg-mint-light border-emerald-400 text-mint-dark';
        else if(i === g.chosen) cls = 'bg-red-50 border-red-300 text-red-700';
        else cls = 'bg-white border-slate-200 text-slate-500';
      }
      html += '<button onclick="gameAnswer(\'' + id + '\',' + i + ')" ' + (g.answered ? 'disabled' : '') + ' class="text-start px-4 py-3 rounded-xl border-2 font-bold transition ' + cls + '">' + escHtml(o) + '</button>';
    });
    html += '</div>';
  }
  if(g.answered){
    var correctText = (r.type === 'order') ? r.correct.join('، ثم ') : r.opts[r.correct];
    feedbackText = (g.lastOk ? 'إجابة صحيحة! أحسنت.' : 'ليست صحيحة بعد — الإجابة الصحيحة هي: ' + correctText + '.') + (r.why ? ' ' + r.why : '');
    html += '<div class="mt-3 rounded-2xl px-4 py-3 font-bold text-sm leading-relaxed ' + (g.lastOk ? 'bg-mint-light border border-emerald-200 text-mint-dark' : 'bg-amber-50 border border-amber-200 text-amber-800') + '">' + escHtml(feedbackText) + '</div>';
    html += '<button onclick="gameNext(\'' + id + '\')" data-game-focus="next" aria-describedby="game-live-' + id + '" class="mt-3 w-full bg-brand hover:bg-brand-dark text-white font-extrabold py-3 rounded-2xl transition">' + (g.idx + 1 >= g.rounds.length ? 'عرض النتيجة' : 'الجولة التالية') + '</button>';
  } else if(g.wrongMsg){
    feedbackText = g.wrongMsg;
    html += '<div class="mt-3 rounded-2xl px-4 py-3 font-bold text-sm bg-amber-50 border border-amber-200 text-amber-800">' + g.wrongMsg + '</div>';
  }
  box.innerHTML = html;
  focusGame(box, focusTarget);
  announceGame(id, box, feedbackText);
}
/* إعادة التركيز بعد إعادة الرسم حتى لا يضيع موضع لوحة المفاتيح:
   «next» لزر الجولة التالية، و«first» لأول زر خيار مفعّل. */
function focusGame(box, focusTarget){
  if(!focusTarget) return;
  var el = null;
  if(focusTarget === 'next'){ el = box.querySelector('[data-game-focus="next"]'); }
  if(!el){ el = box.querySelector('button:not([disabled])'); }
  if(el) el.focus();
}
function gameAnswer(id, i){
  var g = GAMES[id]; if(!g || g.answered) return;
  var r = g.rounds[g.idx];
  g.answered = true; g.chosen = i;
  g.lastOk = (i === r.correct);
  if(g.lastOk) g.score++;
  renderGame(id, 'next');
}
function gameOrder(id, i){
  var g = GAMES[id]; if(!g || g.answered) return;
  var r = g.rounds[g.idx];
  var expected = r.correct[g.picked.length];
  if(r.items[i] === expected){
    g.picked.push(i);
    g.wrongMsg = '';
    if(g.picked.length === r.correct.length){
      g.answered = true; g.lastOk = true; g.score++;
    }
  } else {
    g.wrongMsg = 'ليس هذا هو الترتيب الصحيح — الخطوة الصحيحة التالية هي: ' + escHtml(expected) + '. ابدأ الترتيب من جديد.';
    g.picked = [];
  }
  renderGame(id, g.answered ? 'next' : 'first');
}
function gameNext(id){
  var g = GAMES[id]; if(!g) return;
  g.idx++; g.answered = false; g.chosen = -1; g.picked = []; g.wrongMsg = ''; g.lastOk = false;
  renderGame(id, 'first');
}

/* تهيئة الألعاب الموجودة في الصفحة فقط — renderGame يتجاهل الغائب بأمان. */
document.addEventListener('DOMContentLoaded', function () {
  initGame('seq79', SEQ79);
  initGame('pattern79', PATTERN79);
  initGame('cond79', COND79);
  initGame('print1012', PRINT1012);
  initGame('if1012', IF1012);
  initGame('loops1012', LOOPS1012);
  initGame('lists1315', LISTS1315);
  initGame('algo1315', ALGO1315);
  initGame('java1315', JAVA1315);
});
