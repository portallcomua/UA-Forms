(function($){
'use strict';
const tr=(en,uk)=>UAFAdmin.language==='uk'?uk:en;
const esc=value=>$('<div>').text(value==null?'':String(value)).html();
const makeKey=()=> 'f_'+Math.random().toString(36).slice(2,10);
const defaults={email:'',subject:'New message from {form_title}',submit_label:'',success_message:'',subscription:{post_type:'post',taxonomy:'category',term_ids:[]}};
let schema=window.UAFInitialSchema||{version:2,blocks:[{id:'b_1',title:'',cells:1,ratio:'',new_page:false,fields:[]}]};
let settings=window.UAFFormSettings||$.extend(true,{},defaults);
let selectedField=null,selectedBlock=schema.blocks[0]&&schema.blocks[0].id;

function normalizeSchema(value){
 if(value&&Number(value.version)>=2&&Array.isArray(value.blocks)){
  return {version:2,blocks:value.blocks.map(block=>{
   const fields=Array.isArray(block.fields)?block.fields:[];
   const pageBreak=fields.some(field=>field.type==='pagebreak');
   return Object.assign({},block,{new_page:!!block.new_page||pageBreak,fields:fields.filter(field=>field.type!=='pagebreak')});
  })};
 }
 const fields=Array.isArray(value)?value:[];
 const blocks=[{id:'b_1',title:'',cells:1,ratio:'',legacy_layout:true,new_page:false,fields:[]}];
 fields.forEach((field,index)=>{
  if(field&&field.type==='pagebreak'){
   blocks[blocks.length-1].new_page=true;
   if(index<fields.length-1)blocks.push({id:'b_'+(blocks.length+1),title:'',cells:1,ratio:'',legacy_layout:true,new_page:false,fields:[]});
  }else if(field){blocks[blocks.length-1].fields.push(Object.assign({cell:0},field));}
 });
 return {version:2,blocks:blocks.filter((block,index)=>block.fields.length||index===0)};
}
schema=normalizeSchema(schema);
settings.subscription=settings.subscription||{post_type:'post',taxonomy:'category',term_ids:[]};

const fieldLabels={
 text:tr('Text','Текст'),textarea:tr('Text area','Багаторядковий текст'),editor:tr('Rich text','Форматований текст'),
 email:'Email',phone:tr('Phone','Телефон'),number:tr('Number','Число'),url:tr('Website','Вебсайт'),date:tr('Date','Дата'),
 select:tr('Dropdown list','Випадаючий список'),radio:tr('Radio buttons','Перемикачі'),checkbox:tr('Checkboxes','Прапорці'),
 project_select:tr('Project from UA Project Manager','Проєкт з UA Project Manager'),
 file:tr('File upload','Завантаження файлу'),image:tr('Image upload','Завантаження зображення'),
 viber:'Viber',telegram:'Telegram',heading:tr('Heading','Заголовок'),paragraph:tr('Text block','Текстовий блок'),
 divider:tr('Divider','Розділювач'),image_display:tr('Image block','Зображення з медіатеки'),
 pagebreak:tr('Page break','Розрив сторінки'),subscription:tr('Subscription email','Email підписки'),calculator:tr('Calculator','Калькулятор')
};
const help={
 heading:tr('Section title. Visitors do not enter a value.','Заголовок секції. Відвідувач нічого не вводить.'),
 paragraph:tr('Explanatory text displayed in the form.','Пояснювальний текст у формі.'),
 divider:tr('Visual separator between form sections.','Візуальний роздільник між секціями.'),
 subscription:tr('Email address with double opt-in and selected content source.','Email із підтвердженням підписки та вибраним джерелом контенту.'),
 pagebreak:tr('Starts a new step in the multi-page form.','Починає новий крок багатосторінкової форми.'),
 project_select:tr('Loads active projects from the connected UA Project Manager.','Завантажує активні проєкти з підключеного UA Project Manager.')
};
function currentBlock(){return schema.blocks.find(b=>b.id===selectedBlock)||schema.blocks[schema.blocks.length-1];}
function fieldByKey(key){for(const b of schema.blocks){const f=b.fields.find(x=>x.key===key);if(f)return f;}return null;}
function addField(type,blockId,cell){
 const block=schema.blocks.find(b=>b.id===blockId)||currentBlock();
 if(type==='pagebreak'){block.new_page=true;render();return;}
 let targetCell=Number.isInteger(cell)?cell:null;
 if(targetCell===null){
  const occupied=new Set(block.fields.map(field=>Number(field.cell)||0));
  targetCell=Array.from({length:Math.max(1,Number(block.cells)||1)},(_,index)=>index).find(index=>!occupied.has(index));
  if(!Number.isInteger(targetCell))targetCell=0;
 }
 const f={key:makeKey(),type:type,label:fieldLabels[type]||type,placeholder:'',help:'',required:false,default:'',options:[tr('Option 1','Варіант 1'),tr('Option 2','Варіант 2')],mask:'+38 (099) 999-99-99',min:0,max:100000,step:1,file_max_mb:5,allowed_extensions:['pdf','doc','docx','zip','txt','jpg','jpeg','png','webp'],multiple:false,image_id:0,image_url:'',formula:'',cell:targetCell};
 if(type==='heading')f.label=tr('Section heading','Заголовок секції');
 if(type==='paragraph')f.label=tr('Add explanatory text here.','Додайте пояснювальний текст.');
 if(type==='divider')f.label='';
 if(type==='subscription'){f.label='Email';f.required=true;f.placeholder=tr('Your email address','Ваша електронна адреса');}
 block.fields.push(f);block.legacy_layout=false;selectedField=f.key;selectedBlock=block.id;render();
}
function syncDom(){
 const next=[],allFields=new Map();
 schema.blocks.forEach(block=>(block.fields||[]).forEach(field=>allFields.set(field.key,field)));
 $('#uaf-fields>.uaf-block').each(function(){
  const block=schema.blocks.find(b=>b.id===$(this).data('block-id'));if(!block)return;
  block.fields=[];
  $(this).find('>.uaf-block-cells>.uaf-cell-canvas').each(function(){
   const cell=Number($(this).data('cell'));
   $(this).children('.uaf-field-card').each(function(){
    const field=allFields.get($(this).data('field-key'));
    if(field){field.cell=cell;block.fields.push(field);}
   });
  });
  next.push(block);
 });
 schema.blocks=next;
}
function render(){
 const $root=$('#uaf-fields').empty();
 schema.blocks.forEach((block,index)=>{
  const cells=Math.max(1,Math.min(4,Number(block.cells)||1));
  const ratio=block.ratio||'';
  let h='<section class="uaf-block" data-block-id="'+esc(block.id)+'">';
  h+='<header class="uaf-block-header"><span class="uaf-block-handle" title="'+tr('Drag block','Перетягніть блок')+'">⠿</span><strong>'+tr('Block','Блок')+' '+(index+1)+'</strong>';
  h+='<input class="uaf-block-title" type="text" value="'+esc(block.title||'')+'" placeholder="'+tr('Section title (optional)','Назва секції (необов’язково)')+'">';
  h+='<label>'+tr('Cells','Ячейки')+' <select class="uaf-block-cells-count">';
  for(let n=1;n<=4;n++)h+='<option value="'+n+'" '+(cells===n?'selected':'')+'>'+n+'</option>';
  h+='</select></label>';
  if(cells===2){h+='<label>'+tr('Width ratio','Пропорція')+' <select class="uaf-block-ratio"><option value="">50 / 50</option><option value="33/67" '+(ratio==='33/67'?'selected':'')+'>33 / 67</option><option value="67/33" '+(ratio==='67/33'?'selected':'')+'>67 / 33</option></select></label>';}
  h+='<label class="uaf-new-page"><input type="checkbox" class="uaf-block-new-page" '+(block.new_page?'checked':'')+'> '+tr('New page after block','Нова сторінка після блоку')+'</label>';
  h+='<button type="button" class="button uaf-block-duplicate">'+tr('Duplicate','Дублювати')+'</button><button type="button" class="button uaf-block-up" '+(index===0?'disabled':'')+'>↑</button><button type="button" class="button uaf-block-down" '+(index===schema.blocks.length-1?'disabled':'')+'>↓</button><button type="button" class="button-link-delete uaf-block-delete">'+tr('Delete','Видалити')+'</button></header>';
  h+='<div class="uaf-block-cells" style="--uaf-builder-columns:'+(cells===2&&ratio?ratio.replace('/','fr ')+'fr':'repeat('+cells+',minmax(0,1fr))')+'">';
  for(let c=0;c<cells;c++){
   h+='<div class="uaf-cell-canvas" data-cell="'+c+'"><div class="uaf-cell-label">'+tr('Cell','Ячейка')+' '+(c+1)+'</div>';
   (block.fields||[]).filter(f=>Number(f.cell||0)===c).forEach(f=>{
    h+='<article class="uaf-field-card '+(selectedField===f.key?'selected':'')+'" data-field-key="'+esc(f.key)+'"><span class="uaf-field-handle" title="'+tr('Drag field','Перетягніть поле')+'">⠿</span><span class="uaf-field-name">'+esc(f.label||fieldLabels[f.type]||f.type)+'</span><small>'+esc(fieldLabels[f.type]||f.type)+'</small><button type="button" class="uaf-field-help" title="'+esc(help[f.type]||tr('Field settings and validation are available in the properties panel.','Налаштування та перевірка поля доступні на панелі властивостей.'))+'">?</button><button type="button" class="uaf-field-edit" title="'+tr('Edit','Редагувати')+'">✎</button><button type="button" class="uaf-field-duplicate" title="'+tr('Duplicate','Дублювати')+'">⧉</button><button type="button" class="uaf-field-delete" title="'+tr('Delete','Видалити')+'">×</button></article>';
   });
   h+='</div>';
  }
  h+='</div></section>';
  $root.append(h);
 });
 initSortables();
 renderProperties();
 renderSettings();
}
function initSortables(){
 $('#uaf-fields').sortable({items:'>.uaf-block',handle:'.uaf-block-handle',cancel:'.uaf-block-header input,.uaf-block-header select',update:syncDom});
 $('.uaf-palette-item').attr('draggable','true');
}
let fieldPointerState=null;
let suppressFieldClick=false;
window.UAFDragDebug={pointerdown:0,pointermove:0,pointerup:0,target:null,moved:false};
document.addEventListener('pointerdown',function(event){
 const handle=event.target.closest('.uaf-field-handle');
 if(!handle||event.button!==0)return;
 window.UAFDragDebug.pointerdown++;
 fieldPointerState={key:handle.closest('.uaf-field-card')?.dataset.fieldKey,startX:event.clientX,startY:event.clientY,active:false};
},true);
document.addEventListener('pointermove',function(event){
 if(!fieldPointerState)return;
 window.UAFDragDebug.pointermove++;
 if(!fieldPointerState.active&&Math.hypot(event.clientX-fieldPointerState.startX,event.clientY-fieldPointerState.startY)<5)return;
 fieldPointerState.active=true;
 document.body.classList.add('uaf-field-dragging');
 $('.uaf-cell-canvas').removeClass('uaf-drop-target');
 if(event.clientY<55)window.scrollBy(0,-18);
 if(event.clientY>window.innerHeight-55)window.scrollBy(0,18);
 const element=document.elementFromPoint(event.clientX,event.clientY);
 const cell=element&&element.closest('.uaf-cell-canvas');
 if(cell)cell.classList.add('uaf-drop-target');
 event.preventDefault();
},true);
document.addEventListener('pointerup',function(event){
 if(!fieldPointerState)return;
 window.UAFDragDebug.pointerup++;
 const state=fieldPointerState;
 fieldPointerState=null;
 document.body.classList.remove('uaf-field-dragging');
 $('.uaf-cell-canvas').removeClass('uaf-drop-target');
 if(!state.active)return;
 const element=document.elementFromPoint(event.clientX,event.clientY);
 const cell=element&&element.closest('.uaf-cell-canvas');
 window.UAFDragDebug.target=cell?{cell:cell.dataset.cell,block:cell.closest('.uaf-block')?.dataset.blockId}:null;
 if(!cell)return;
 const targetCard=element&&element.closest('.uaf-field-card');
 const targetBlock=cell.closest('.uaf-block')?.dataset.blockId;
 moveField(state.key,targetBlock,Number(cell.dataset.cell),targetCard?targetCard.dataset.fieldKey:'',event.clientY);
 window.UAFDragDebug.moved=true;
 suppressFieldClick=true;
 window.setTimeout(()=>{suppressFieldClick=false;},250);
},true);
document.addEventListener('pointercancel',function(){
 fieldPointerState=null;
 document.body.classList.remove('uaf-field-dragging');
 $('.uaf-cell-canvas').removeClass('uaf-drop-target');
},true);
function moveField(fieldKey,targetBlockId,targetCell,targetCard,clientY){
 const field=fieldByKey(fieldKey);
 const sourceBlock=schema.blocks.find(block=>block.fields.some(item=>item.key===fieldKey));
 const targetBlock=schema.blocks.find(block=>block.id===targetBlockId);
 if(!field||!sourceBlock||!targetBlock)return;
 sourceBlock.fields=sourceBlock.fields.filter(item=>item.key!==fieldKey);
 sourceBlock.legacy_layout=false;
 targetBlock.legacy_layout=false;
 field.cell=targetCell;
 let index=targetBlock.fields.length;
 if(targetCard&&targetCard!==fieldKey){
  const targetField=fieldByKey(targetCard);
  const targetIndex=targetField?targetBlock.fields.indexOf(targetField):-1;
  if(targetIndex>=0){
   const element=document.querySelector('.uaf-field-card[data-field-key="'+CSS.escape(targetCard)+'"]');
   const rect=element&&element.getBoundingClientRect();
   index=targetIndex+(rect&&clientY>rect.top+rect.height/2?1:0);
  }
 }
 targetBlock.fields.splice(index,0,field);
 selectedField=fieldKey;
 selectedBlock=targetBlockId;
 render();
}
$(document).on('dragstart','.uaf-palette-item',function(e){
 const transfer=e.originalEvent&&e.originalEvent.dataTransfer;
 if(!transfer)return;
 transfer.setData('text/uaf-field-type',String($(this).data('type')||''));
 transfer.effectAllowed='copy';
});
$(document).on('dragover','.uaf-cell-canvas',function(e){
 e.preventDefault();
 if(e.originalEvent&&e.originalEvent.dataTransfer){
  e.originalEvent.dataTransfer.dropEffect=e.originalEvent.dataTransfer.types.includes('text/uaf-field-key')?'move':'copy';
 }
});
$(document).on('drop','.uaf-cell-canvas',function(e){
 e.preventDefault();
 const transfer=e.originalEvent&&e.originalEvent.dataTransfer;
 if(!transfer)return;
 const blockId=$(this).closest('.uaf-block').data('block-id');
 const cell=Number($(this).data('cell'));
 const fieldKey=transfer.getData('text/uaf-field-key');
 if(fieldKey){
  const targetCard=$(e.target).closest('.uaf-field-card').data('field-key')||'';
  moveField(fieldKey,blockId,cell,targetCard,e.originalEvent.clientY);
  return;
 }
 const type=transfer.getData('text/uaf-field-type');
 if(type&&fieldLabels[type])addField(type,blockId,cell);
});
function renderProperties(){
 const f=fieldByKey(selectedField),$p=$('#uaf-properties').empty();
 if(!f){$p.html('<p>'+tr('Select a field to edit it.','Оберіть поле для редагування.')+'</p>');return;}
 const block=schema.blocks.find(b=>b.fields.some(x=>x.key===f.key));
 const staticField=['heading','paragraph','divider','pagebreak'].includes(f.type);
 let h='<p class="uaf-property-hint">'+esc(help[f.type]||'')+'</p>';
 h+='<label>'+tr('Field label / text','Назва поля / текст')+(f.type==='paragraph'?'<textarea id="uaf-prop-label">'+esc(f.label)+'</textarea>':'<input id="uaf-prop-label" value="'+esc(f.label)+'">')+'</label>';
 h+='<label>'+tr('Field key','Ключ поля')+'<input id="uaf-prop-key" value="'+esc(f.key)+'" pattern="[a-zA-Z0-9_]+"></label>';
 if(!staticField){
  h+='<label>'+tr('Placeholder','Плейсхолдер')+'<input id="uaf-prop-placeholder" value="'+esc(f.placeholder||'')+'"></label>';
  h+='<label>'+tr('Help text','Підказка під полем')+'<input id="uaf-prop-help" value="'+esc(f.help||'')+'"></label>';
  h+='<label><input id="uaf-prop-required" type="checkbox" '+(f.required?'checked':'')+'> '+tr('Required field','Обов’язкове поле')+'</label>';
  h+='<label>'+tr('Cell','Ячейка')+' <select id="uaf-prop-cell">';
  for(let c=0;c<block.cells;c++)h+='<option value="'+c+'" '+(Number(f.cell||0)===c?'selected':'')+'>'+(c+1)+'</option>';
  h+='</select></label>';
  h+='<label>'+tr('Default value','Значення за замовчуванням')+'<input id="uaf-prop-default" value="'+esc(f.default||'')+'"></label>';
 }
 if(['phone','viber'].includes(f.type))h+='<label>'+tr('Phone mask (9 = digit)','Маска телефону (9 = цифра)')+'<input id="uaf-prop-mask" value="'+esc(f.mask||'+38 (099) 999-99-99')+'"></label>';
 if(['select','radio','checkbox'].includes(f.type))h+='<label>'+tr('Options (one per line)','Варіанти (по одному в рядку)')+'<textarea id="uaf-prop-options">'+esc((f.options||[]).join('\n'))+'</textarea></label>';
 if(f.type==='select')h+='<label><input id="uaf-prop-multiple" type="checkbox" '+(f.multiple?'checked':'')+'> '+tr('Allow multiple selection','Дозволити множинний вибір')+'</label>';
 if(['number','calculator'].includes(f.type))h+='<label>'+tr('Minimum','Мінімум')+'<input id="uaf-prop-min" type="number" value="'+(f.min??0)+'"></label><label>'+tr('Maximum','Максимум')+'<input id="uaf-prop-max" type="number" value="'+(f.max??100000)+'"></label><label>'+tr('Step','Крок')+'<input id="uaf-prop-step" type="number" value="'+(f.step??1)+'"></label>';
 if(f.type==='date')h+='<label>'+tr('Minimum date','Мінімальна дата')+'<input id="uaf-prop-min" type="date" value="'+esc(f.min||'')+'"></label><label>'+tr('Maximum date','Максимальна дата')+'<input id="uaf-prop-max" type="date" value="'+esc(f.max||'')+'"></label>';
 if(f.type==='file'||f.type==='image'){h+='<label>'+tr('Maximum file size (MB)','Максимальний розмір файлу (МБ)')+'<input id="uaf-prop-file-size" type="number" min="1" max="20" value="'+(f.file_max_mb||5)+'"></label>';if(f.type==='file')h+='<label>'+tr('Allowed extensions (comma-separated)','Дозволені розширення через кому')+'<input id="uaf-prop-extensions" value="'+esc((f.allowed_extensions||[]).join(', '))+'"></label>';}
 if(f.type==='editor')h+='<label><input id="uaf-prop-teeny" type="checkbox" '+(f.editor_teeny?'checked':'')+'> '+tr('Use compact editor toolbar','Компактна панель редактора')+'</label>';
 if(f.type==='image_display')h+='<button type="button" class="button" id="uaf-image-select">'+tr('Choose image from Media Library','Вибрати зображення з медіатеки')+'</button><input id="uaf-prop-image-url" readonly value="'+esc(f.image_url||'')+'">';
 if(f.type==='calculator')h+='<label>'+tr('Formula','Формула')+'<input id="uaf-prop-formula" value="'+esc(f.formula||'')+'"></label>';
 $p.html(h);
 function updateProperty(el){
  const id=el.id;
  if(id==='uaf-prop-label')f.label=el.value;
  if(id==='uaf-prop-placeholder')f.placeholder=el.value;
  if(id==='uaf-prop-help')f.help=el.value;
  if(id==='uaf-prop-required')f.required=el.checked;
  if(id==='uaf-prop-cell')f.cell=Number(el.value);
  if(id==='uaf-prop-default')f.default=el.value;
  if(id==='uaf-prop-mask')f.mask=el.value;
  if(id==='uaf-prop-options')f.options=el.value.split('\n').map(x=>x.trim()).filter(Boolean);
  if(id==='uaf-prop-multiple')f.multiple=el.checked;
  if(id==='uaf-prop-teeny')f.editor_teeny=el.checked;
  if(id==='uaf-prop-min')f.min=el.value;
  if(id==='uaf-prop-max')f.max=el.value;
  if(id==='uaf-prop-step')f.step=el.value;
  if(id==='uaf-prop-file-size')f.file_max_mb=Math.max(1,Math.min(20,Number(el.value)||5));
  if(id==='uaf-prop-extensions')f.allowed_extensions=el.value.split(',').map(x=>x.trim().toLowerCase().replace(/[^a-z0-9]/g,'')).filter(Boolean);
  if(id==='uaf-prop-formula')f.formula=el.value;
  if(id==='uaf-prop-image-url')f.image_url=el.value;
}
$p.find('input:not([type=checkbox]):not([id=uaf-prop-key]),textarea').on('input',function(){
  updateProperty(this);
  if(this.id==='uaf-prop-label')$('.uaf-field-card[data-field-key="'+f.key+'"] .uaf-field-name').text(f.label);
});
$p.find('input[type=checkbox],select').on('change',function(){updateProperty(this);render();});
 $p.find('#uaf-prop-extensions').on('input',function(){updateProperty(this);});
$p.find('textarea').on('change',function(){updateProperty(this);});
$p.find('#uaf-prop-key').on('change',function(){
  const key=this.value.toLowerCase().replace(/[^a-z0-9_]/g,'_');
  if(key&&key!==f.key&&!fieldByKey(key)){f.key=key;selectedField=key;render();}
  else this.value=f.key;
});
}
function refreshDependencyNotices(){
 const $target=$('#uaf-builder-dependencies');if(!$target.length)return;
 $.post(UAFAdmin.ajax,{action:'uaf_check_dependencies',nonce:UAFAdmin.nonce,schema:JSON.stringify(schema),settings:JSON.stringify(settings)}).done(r=>{
  if(!r.success||!Array.isArray(r.data))return;
  let html='';
  r.data.forEach(item=>{
   html+='<div class="notice notice-warning inline"><p>'+esc(item.message)+' <a href="'+esc(item.install_url)+'">'+tr('Install / connect','Встановити / підключити')+'</a> · <a href="'+esc(item.url)+'" target="_blank" rel="noopener">'+tr('Details','Детальніше')+'</a></p></div>';
  });
  $target.html(html);
 });
}
function renderSettings(){
 const $box=$('#uaf-form-settings');if(!$box.length)return;
 settings.subscription=settings.subscription||{post_type:'post',taxonomy:'category',term_ids:[]};
 const hasSubscription=schema.blocks.some(b=>b.fields.some(f=>f.type==='subscription'));
 const hasProjectSelect=schema.blocks.some(b=>b.fields.some(f=>f.type==='project_select'));
 let h='<label>'+tr('Recipient email','Email отримувача')+'<input id="uaf-setting-email" type="email" value="'+esc(settings.email||'')+'" placeholder="'+tr('Use global default','За замовчуванням — глобальний email')+'"></label>';
 h+='<label>'+tr('Email subject','Тема листа')+'<input id="uaf-setting-subject" value="'+esc(settings.subject||'New message from {form_title}')+'"></label><small>{form_title}, {project}, {name}, {email}</small>';
 h+='<label>'+tr('Submit button text','Текст кнопки відправки')+'<input id="uaf-setting-submit" value="'+esc(settings.submit_label||'')+'"></label>';
 h+='<label>'+tr('Success message','Повідомлення після відправки')+'<textarea id="uaf-setting-success">'+esc(settings.success_message||'')+'</textarea></label>';
 if(hasProjectSelect){
  h+='<hr><h3>'+tr('UA Project Manager','UA Project Manager')+'</h3><p>'+tr('Refresh the active project list used by the support form.','Оновіть список активних проєктів для форми саппорту.')+'</p><button type="button" class="button" id="uaf-refresh-projects">'+tr('Refresh project list','Оновити список проєктів')+'</button> <span id="uaf-project-refresh-status" role="status"></span>';
 }
 if(hasSubscription){
  const source=settings.subscription.post_type||'post';
  h+='<hr><h3>'+tr('Subscription source','Джерело підписки')+'</h3><label><select id="uaf-sub-source"><option value="post" '+(source==='post'?'selected':'')+'>WordPress — '+tr('posts','записи')+'</option><option value="product" '+(source==='product'?'selected':'')+'>WooCommerce — '+tr('products','товари')+'</option><option value="hp_listing" '+(source==='hp_listing'?'selected':'')+'>HivePress — '+tr('listings','оголошення')+'</option></select></label><div id="uaf-sub-terms"><small>'+tr('Loading categories…','Завантаження категорій…')+'</small></div>';
 }
 $box.html(h);
 $box.find('input,textarea').on('input change',function(){
  if(this.id==='uaf-setting-email')settings.email=this.value;
  if(this.id==='uaf-setting-subject')settings.subject=this.value;
  if(this.id==='uaf-setting-submit')settings.submit_label=this.value;
  if(this.id==='uaf-setting-success')settings.success_message=this.value;
 });
 if(hasSubscription)loadSubscriptionTerms();
 refreshDependencyNotices();
}
function loadSubscriptionTerms(){
 const source=settings.subscription.post_type||'post';
 $.post(UAFAdmin.ajax,{action:'uaf_subscription_terms',nonce:UAFAdmin.nonce,post_type:source}).done(r=>{
  if(!r.success){$('#uaf-sub-terms').html('<small>'+esc(r.data?.message||tr('Could not load categories.','Не вдалося завантажити категорії.'))+'</small>');return;}
  settings.subscription.taxonomy=r.data.taxonomy;
  const selected=(settings.subscription.term_ids||[]).map(Number);
  let html='<label><input type="checkbox" id="uaf-sub-all" '+(selected.length?'':'checked')+'> '+tr('All categories','Усі категорії')+'</label>';
  if(r.data.terms.length){html+='<div class="uaf-sub-term-list">';r.data.terms.forEach(term=>{html+='<label><input type="checkbox" class="uaf-sub-term" value="'+term.id+'" '+(selected.includes(Number(term.id))?'checked':'')+'> '+esc(term.name)+'</label>';});html+='</div>';}
  else html+='<small>'+tr('No categories found for this source.','Для цього джерела категорій не знайдено.')+'</small>';
  $('#uaf-sub-terms').html(html);
  $('#uaf-sub-all').on('change',function(){if(this.checked){settings.subscription.term_ids=[];$('.uaf-sub-term').prop('checked',false);}});
  $('.uaf-sub-term').on('change',function(){settings.subscription.term_ids=$('.uaf-sub-term:checked').map(function(){return Number(this.value);}).get();$('#uaf-sub-all').prop('checked',settings.subscription.term_ids.length===0);});
 });
}
$(document).on('click','#uaf-refresh-projects',function(){
 const button=$(this),status=$('#uaf-project-refresh-status');
 button.prop('disabled',true);status.text(tr('Refreshing…','Оновлення…'));
 $.post(UAFAdmin.ajax,{action:'uaf_refresh_projects',nonce:UAFAdmin.nonce}).done(r=>{
  if(!r.success){status.text(r.data?.message||tr('Could not refresh projects.','Не вдалося оновити проєкти.'));return;}
  status.text(r.data.message||tr('Project list refreshed.','Список проєктів оновлено.'));
  refreshDependencyNotices();
 }).fail(xhr=>status.text(xhr.responseJSON?.data?.message||tr('Could not refresh projects.','Не вдалося оновити проєкти.'))).always(()=>button.prop('disabled',false));
});
$(document).on('change','#uaf-sub-source',function(){
 const map={post:'category',product:'product_cat',hp_listing:'hp_listing_category'};
 settings.subscription={post_type:this.value,taxonomy:map[this.value],term_ids:[]};
 loadSubscriptionTerms();refreshDependencyNotices();
});
function saveForm(){
 const $button=$('#uaf-save');$button.prop('disabled',true);$('#uaf-status').text(tr('Saving…','Збереження…'));
 syncDom();
 const editingTemplate=!!window.UAFTemplateEdit;
 const payload={action:editingTemplate?'uaf_template_update':'uaf_save',nonce:UAFAdmin.nonce,id:window.UAFFormId||0,template_id:window.UAFTemplateId||0,title:$('#uaf-title').val(),schema:JSON.stringify(schema),settings:JSON.stringify(settings),columns:1};
 return $.post(UAFAdmin.ajax,payload).then(r=>{
  if(!r.success)throw new Error(r.data?.message||tr('Could not save.','Не вдалося зберегти.'));
  if(editingTemplate){$('#uaf-status').text(tr('Template saved','Шаблон збережено'));return r;}
  window.UAFFormId=r.data.id;$('#uaf-shortcode').text(r.data.shortcode);$('#uaf-status').text(tr('Saved','Збережено'));
  const url=new URL(window.location.href);url.searchParams.set('form',r.data.id);url.searchParams.delete('use_template');history.replaceState({},'',url.toString());
  let $row=$('#uaf-forms-list').find('tr[data-form-id="'+r.data.id+'"]');
  if(!$row.length){$row=$('<tr data-form-id="'+r.data.id+'"><td class="uaf-list-name"></td><td><code class="uaf-list-shortcode"></code> <button type="button" class="button-link uaf-copy-shortcode">'+tr('Copy','Копіювати')+'</button></td><td class="uaf-list-dependencies"></td><td><a class="uaf-list-edit"></a></td></tr>');$('#uaf-forms-list').prepend($row);}
  $row.find('.uaf-list-name').text($('#uaf-title').val());$row.find('.uaf-list-shortcode').text(r.data.shortcode);$row.find('.uaf-copy-shortcode').attr('data-copy-shortcode',r.data.shortcode);const deps=r.data.dependencies||[];$row.find('.uaf-list-dependencies').html(deps.length?deps.map(item=>'<span class="uaf-dependency-warning">'+esc(item.message)+'</span> <a href="'+esc(item.install_url)+'">'+tr('Install','Встановити')+'</a>').join('<br>'):'—');$row.find('.uaf-list-edit').attr('href',url.toString()).text(tr('Edit','Редагувати'));
  return r;
 }).catch(e=>{$('#uaf-status').text(e.message||tr('Save failed','Не вдалося зберегти'));throw e;}).always(()=> $button.prop('disabled',false));
}
$(document).on('click','#uaf-add-block',function(){
 const id='b_'+Math.random().toString(36).slice(2,8);schema.blocks.push({id,title:'',cells:1,ratio:'',new_page:false,fields:[]});selectedBlock=id;render();
});
$(document).on('click','.uaf-block-duplicate',function(){
 const id=$(this).closest('.uaf-block').data('block-id'),index=schema.blocks.findIndex(b=>b.id===id),copy=JSON.parse(JSON.stringify(schema.blocks[index]));
 copy.id='b_'+Math.random().toString(36).slice(2,8);copy.fields.forEach(f=>f.key=makeKey());schema.blocks.splice(index+1,0,copy);selectedBlock=copy.id;render();
});
$(document).on('click','.uaf-block-delete',function(){
 if(schema.blocks.length===1){alert(tr('A form must contain at least one block.','Форма повинна містити щонайменше один блок.'));return;}
 const id=$(this).closest('.uaf-block').data('block-id');schema.blocks=schema.blocks.filter(b=>b.id!==id);selectedBlock=schema.blocks[0].id;render();
});
$(document).on('click','.uaf-block-up,.uaf-block-down',function(){
 const id=$(this).closest('.uaf-block').data('block-id'),i=schema.blocks.findIndex(b=>b.id===id),j=i+($(this).hasClass('uaf-block-up')?-1:1);
 if(j<0||j>=schema.blocks.length)return;[schema.blocks[i],schema.blocks[j]]=[schema.blocks[j],schema.blocks[i]];render();
});
$(document).on('input','.uaf-block-title',function(){const b=schema.blocks.find(x=>x.id===$(this).closest('.uaf-block').data('block-id'));if(b)b.title=this.value;});
$(document).on('change','.uaf-block-cells-count,.uaf-block-ratio,.uaf-block-new-page',function(){
 const $block=$(this).closest('.uaf-block'),b=schema.blocks.find(x=>x.id===$block.data('block-id'));if(!b)return;
 if(this.classList.contains('uaf-block-cells-count')){b.cells=Number(this.value);b.legacy_layout=false;b.fields.forEach(f=>f.cell=Math.min(b.cells-1,Number(f.cell)||0));if(b.cells!==2)b.ratio='';}
 if(this.classList.contains('uaf-block-ratio'))b.ratio=this.value;
 if(this.classList.contains('uaf-block-new-page'))b.new_page=this.checked;
 render();
});
$(document).on('click','.uaf-field-card',function(e){
 if(suppressFieldClick||$(e.target).closest('button').length)return;
 selectedField=$(this).data('field-key');selectedBlock=$(this).closest('.uaf-block').data('block-id');render();
});
$(document).on('click','.uaf-field-edit',function(e){e.stopPropagation();selectedField=$(this).closest('.uaf-field-card').data('field-key');render();});
$(document).on('click','.uaf-field-delete',function(e){e.stopPropagation();const key=$(this).closest('.uaf-field-card').data('field-key');const b=schema.blocks.find(x=>x.fields.some(f=>f.key===key));if(b)b.fields=b.fields.filter(f=>f.key!==key);if(selectedField===key)selectedField=null;render();});
$(document).on('click','.uaf-field-duplicate',function(e){e.stopPropagation();const key=$(this).closest('.uaf-field-card').data('field-key'),f=fieldByKey(key),b=schema.blocks.find(x=>x.fields.includes(f));if(!f||!b)return;const copy=JSON.parse(JSON.stringify(f));copy.key=makeKey();b.fields.splice(b.fields.indexOf(f)+1,0,copy);selectedField=copy.key;render();});
$(document).on('click','.uaf-field-help',function(e){e.stopPropagation();alert($(this).attr('title'));});
$(document).on('click','.uaf-palette-help',function(e){e.stopPropagation();alert($(this).attr('title'));});
$(document).on('click','.uaf-palette-item',function(){const block=currentBlock();let target=0;for(let c=0;c<block.cells;c++){if(!block.fields.some(f=>Number(f.cell||0)===c)){target=c;break;}}addField($(this).data('type'),block.id,target);});
$(document).on('click','#uaf-save',function(){saveForm().catch(()=>{});});
$(document).on('click','.uaf-copy-shortcode',function(){const value=$(this).attr('data-copy-shortcode')||$('#uaf-shortcode').text();if(!value)return;if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(value).then(()=>$('#uaf-status').text(tr('Copied','Скопійовано')));}else{window.prompt(tr('Copy shortcode','Скопіюйте шорткод'),value);}});
$(document).on('click','#uaf-save-template',function(){
 const title=prompt(tr('Template name:','Назва шаблону:'),$('#uaf-title').val());if(!title)return;syncDom();
 $.post(UAFAdmin.ajax,{action:'uaf_template_save',nonce:UAFAdmin.nonce,title,schema:JSON.stringify(schema),settings:JSON.stringify(settings)}).done(r=>{if(r.success)alert(tr('Template saved.','Шаблон збережено.'));else alert(r.data?.message||tr('Could not save template.','Не вдалося зберегти шаблон.'));});
});
$(document).on('click','.uaf-template-preview',function(){
 const raw=$(this).data('schema'),title=$(this).data('title'),opts=$(this).data('settings');
 if(schema.blocks.some(b=>b.fields.length)&&!confirm(tr('Replace the current form with this template?','Замінити поточну форму цим шаблоном?')))return;
 schema=normalizeSchema(raw);settings=opts||settings;selectedField=null;selectedBlock=schema.blocks[0]&&schema.blocks[0].id;$('#uaf-title').val(title||'');render();
});
$(document).on('click','#uaf-preview',function(){
 const previewWindow=window.open('about:blank','_blank');
 if(!previewWindow){status(tr('Allow pop-ups to preview this form.','Дозвольте спливаючі вікна для попереднього перегляду форми.'));return;}
 previewWindow.opener=null;
 saveForm().then(r=>{
  const url=new URL(UAFAdmin.previewUrl||window.location.href);
  url.searchParams.set('form',r.data.id);
  url.searchParams.set('uaf_preview','1');
  previewWindow.location.href=url.toString();
 }).catch(()=>previewWindow.close());
});
$(document).on('click','#uaf-image-select',function(e){
 e.preventDefault();if(!window.wp||!wp.media)return;const frame=wp.media({title:tr('Choose image','Виберіть зображення'),button:{text:tr('Use image','Використати')},library:{type:'image'},multiple:false});
 frame.on('select',function(){const item=frame.state().get('selection').first().toJSON(),f=fieldByKey(selectedField);if(f){f.image_id=item.id;f.image_url=item.url;render();}});frame.open();
});
render();
})(jQuery);
