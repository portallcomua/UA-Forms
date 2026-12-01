(function($){'use strict';
let fields=Array.isArray(window.UAFInitial)?window.UAFInitial:[],selected=null;
if(fields.some(f=>f&&f.type==='subscription'))fields=[fields.find(f=>f&&f.type==='subscription')];
const uk=UAFAdmin.language==='uk',tr=(en,ua)=>uk?ua:en;
const labels={text:tr('Text','Текст'),textarea:tr('Text area','Багаторядковий текст'),editor:tr('Rich text','Форматований текст'),email:'Email',phone:tr('Phone','Телефон'),number:tr('Number','Число'),url:tr('Website','Вебсайт'),radio:tr('Radio buttons','Перемикачі'),checkbox:tr('Checkboxes','Прапорці'),select:tr('Dropdown list','Випадаючий список'),date:tr('Date','Дата'),file:tr('File upload','Завантаження файлу'),image:tr('Image upload','Завантаження зображення'),image_display:tr('Image block','Блок зображення'),viber:'Viber',telegram:'Telegram',heading:tr('Heading','Заголовок'),paragraph:tr('Text block','Текстовий блок'),divider:tr('Divider','Розділювач'),calculator:tr('Calculator (Pro)','Калькулятор (PRO)'),pagebreak:tr('New page (Pro)','Нова сторінка (PRO)'),subscription:tr('Email subscription','Підписка на розсилку')};
const descriptions={
 text:tr('A one-line text input for a name or short answer.','Однорядкове поле для імені або короткої відповіді.'),
 textarea:tr('A larger field for a message or detailed answer.','Велике поле для повідомлення або розгорнутої відповіді.'),
 editor:tr('A rich text area with basic formatting controls.','Поле тексту з кнопками форматування.'),
 email:tr('Validates the visitor’s email address.','Перевіряє правильність email-адреси відвідувача.'),
 phone:tr('Phone number. Set your own mask in the field properties. Use 9 for a digit.','Номер телефону. Властивості поля дозволяють задати власну маску. Символ 9 означає цифру.'),
 number:tr('A numeric input with optional limits.','Числове поле з можливістю обмежити значення.'),
 url:tr('A website address.','Адреса вебсайту.'),
 radio:tr('Choose exactly one option.','Відвідувач може вибрати лише один варіант.'),
 checkbox:tr('Choose one or more options.','Можна вибрати один або декілька варіантів.'),
 select:tr('A compact dropdown list of options.','Компактний список варіантів, що відкривається натисканням.'),
 date:tr('A date picker.','Вибір дати з календаря.'),
 file:tr('Lets the visitor attach a document (up to 5 MB).','Дозволяє додати документ (до 5 МБ).'),
 image:tr('Lets the visitor upload an image (up to 5 MB).','Дозволяє завантажити зображення (до 5 МБ).'),
 image_display:tr('Displays an image from your WordPress Media Library.','Показує зображення з медіатеки WordPress.'),
 viber:tr('A phone number with a Viber contact link.','Номер телефону з посиланням для відкриття Viber.'),
 telegram:tr('A phone number with a Telegram contact link.','Номер телефону з посиланням для відкриття Telegram.'),
 heading:tr('A section title. It is not an input and visitors do not submit a value.','Заголовок розділу. Це не поле введення, відвідувач нічого не вводить.'),
 paragraph:tr('An explanatory text displayed between fields.','Пояснювальний текст між полями форми.'),
 divider:tr('A horizontal line that visually separates form sections.','Горизонтальна лінія для візуального поділу частин форми.'),
 calculator:tr('Calculates a value from other numeric fields. Pro feature.','Обчислює значення на основі інших числових полів. Функція PRO.'),
 pagebreak:tr('Starts the next page of a multi-step form. Pro feature.','Починає наступну сторінку багатокрокової форми. Функція PRO.'),
 subscription:tr('A special email-only form. Visitors confirm their address, then receive an email when a new post is published.','Спеціальна форма лише для email. Відвідувач підтверджує адресу, після чого отримує листи про нові опубліковані записи.')
};
const key=()=> 'f_'+Math.random().toString(36).slice(2,11),esc=s=>$('<div>').text(s==null?'':String(s)).html();
function render(){
 const $c=$('#uaf-fields').empty();
 fields.forEach(f=>{
  const preview=f.type==='image_display'&&f.image_url?'<img class="uaf-image-preview" src="'+esc(f.image_url)+'" alt="">':'';
  const staticField=['heading','paragraph','divider'].includes(f.type);
  $c.append('<div class="uaf-field-card '+(selected===f.key?'selected':'')+(staticField?' uaf-static-card':'')+'" data-key="'+esc(f.key)+'" style="width:calc('+Math.min(100,Math.max(10,f.width||100))+'% - 12px);height:'+Math.max(65,f.height||100)+'px;min-height:65px"><span class="uaf-drag" title="'+tr('Drag to reorder','Перетягніть для зміни порядку')+'">⠿</span><b>'+esc(f.label||labels[f.type]||f.type)+'</b>'+preview+'<small>'+esc(labels[f.type]||f.type)+' · '+(f.width||100)+'%</small><button type="button" class="uaf-help" title="'+esc(descriptions[f.type]||'')+'" aria-label="'+tr('Help','Підказка')+'">?</button><button type="button" class="uaf-del" aria-label="'+tr('Remove field','Видалити поле')+'">×</button></div>');
 });
 $c.sortable({items:'.uaf-field-card',handle:'.uaf-drag',update:function(){const order=$(this).children().map(function(){return $(this).data('key')}).get();fields.sort((a,b)=>order.indexOf(a.key)-order.indexOf(b.key));}});
 if($.fn.resizable){$c.children('.uaf-field-card').resizable({handles:'e,s,se',minWidth:90,minHeight:65,stop:function(e,ui){const f=fields.find(x=>x.key===$(this).data('key'));if(f){f.width=Math.max(10,Math.min(100,Math.round(ui.size.width/Math.max(1,$('#uaf-fields').width())*100)));f.height=Math.max(30,Math.min(800,Math.round(ui.size.height)));render();}}});}
}
function props(){
 const f=fields.find(x=>x.key===selected),$p=$('#uaf-properties').empty();
 if(!f){$p.html('<p>'+tr('Select a field to edit it.','Оберіть поле для редагування.')+'</p>');return;}
 const staticField=['heading','paragraph','divider'].includes(f.type);
 let h='<div class="uaf-property-help">'+esc(descriptions[f.type]||'')+'</div><label>'+tr('Field label / text','Назва поля / текст')+'<input id="p-label" value="'+esc(f.label)+'"></label>';
 if(!staticField&&f.type!=='divider')h+='<label>'+tr('Placeholder','Підказка всередині поля')+'<input id="p-ph" value="'+esc(f.placeholder)+'"></label>';
 if(!staticField)h+='<label>'+tr('Help text','Пояснення під полем')+'<input id="p-help" value="'+esc(f.help)+'"></label>';
 if(f.type==='phone'||f.type==='viber'||f.type==='telegram')h+='<label>'+tr('Phone mask','Маска телефону')+'<input id="p-mask" value="'+esc(f.mask||'+38 (999) 999-99-99')+'" placeholder="+38 (999) 999-99-99"><small>'+tr('Use 9 for each digit. Other characters are shown as entered.','Використовуйте 9 для кожної цифри. Інші символи маски відображаються без змін.')+'</small></label>';
 if(!staticField)h+='<label>'+tr('Width (%)','Ширина (%)')+'<input id="p-width" type="number" min="10" max="100" value="'+(f.width||100)+'"></label>';
 if(!staticField)h+='<label><input id="p-required" type="checkbox" '+(f.required?'checked':'')+'> '+tr('Required field','Обов’язкове поле')+'</label>';
 h+='<p class="description">'+tr('Internal field key:','Внутрішній ключ поля:')+' <code>'+esc(f.key)+'</code></p>';
 if(f.type==='image_display')h+='<label>'+tr('Image','Зображення')+' <button type="button" class="button" id="p-image-select">'+tr('Choose from Media Library','Вибрати з медіатеки')+'</button></label><input id="p-image-url" readonly value="'+esc(f.image_url||'')+'">';
 if(['radio','checkbox','select'].includes(f.type))h+='<label>'+tr('Options (one per line)','Варіанти (по одному в рядку)')+'<textarea id="p-options">'+esc((f.options||[]).join('\n'))+'</textarea></label>';
 if(f.type==='calculator')h+='<label>'+tr('Formula','Формула')+'<input id="p-formula" value="'+esc(f.formula||'')+'" placeholder="{f_price}*{f_quantity}"></label><label>'+tr('Minimum','Мінімум')+'<input id="p-min" type="number" value="'+(f.min||0)+'"></label><label>'+tr('Maximum','Максимум')+'<input id="p-max" type="number" value="'+(f.max||100000)+'"></label><label>'+tr('Step','Крок')+'<input id="p-step" type="number" value="'+(f.step||1)+'"></label>';
 $p.html(h);
 $p.find('input,textarea').on('input change',function(){
  const id=this.id;if(id==='p-label')f.label=this.value;if(id==='p-ph')f.placeholder=this.value;if(id==='p-help')f.help=this.value;if(id==='p-mask')f.mask=this.value;
  if(id==='p-width')f.width=Math.min(100,Math.max(10,+this.value||10));if(id==='p-required')f.required=this.checked;
  if(id==='p-options')f.options=this.value.split('\n').map(x=>x.trim()).filter(Boolean);if(id==='p-formula')f.formula=this.value;if(id==='p-min')f.min=+this.value;if(id==='p-max')f.max=+this.value;if(id==='p-step')f.step=+this.value;
  render();
 });
}
function addField(type){
 if(type==='subscription'&&fields.length){alert(tr('Email subscription is a dedicated form. Create it separately from contact forms.','Підписка на email — це окрема форма. Створіть її окремо від контактної форми.'));return;}
 if(type!=='subscription'&&fields.some(f=>f.type==='subscription')){alert(tr('Remove the email subscription field before adding other fields.','Видаліть поле підписки, перш ніж додавати інші поля.'));return;}
 const f={key:key(),type,label:labels[type]||type,required:false,placeholder:'',help:'',mask:'+38 (999) 999-99-99',width:100,height:100,image_url:'',options:[tr('Option 1','Варіант 1'),tr('Option 2','Варіант 2')],default:'',min:0,max:100000,step:1};
 if(type==='subscription'){f.label=tr('Email address','Електронна адреса');f.required=true;f.placeholder=tr('Your email address','Ваша електронна адреса');}
 if(type==='heading')f.label=tr('Section heading','Заголовок розділу');
 if(type==='paragraph')f.label=tr('Add your explanatory text here.','Додайте тут пояснювальний текст.');
 if(type==='divider')f.label='';
 fields.push(f);selected=f.key;render();props();
}
function saveForm(){
 const b=$('#uaf-save');b.prop('disabled',true);$('#uaf-status').text(tr('Saving…','Збереження…'));
 return $.post(UAFAdmin.ajax,{action:'uaf_save',nonce:UAFAdmin.nonce,id:window.UAFFormId||0,title:$('#uaf-title').val(),schema:JSON.stringify(fields),columns:$('#uaf-columns').val()}).then(r=>{
  if(!r.success)throw new Error(r.data?.message||tr('Could not save form.','Не вдалося зберегти форму.'));
  window.UAFFormId=r.data.id;$('#uaf-shortcode').text(r.data.shortcode);$('#uaf-status').text(tr('Saved','Збережено'));
  const url=new URL(window.location.href);url.searchParams.set('form',r.data.id);history.replaceState({},'',url.toString());
  const $body=$('#uaf-forms-list');let $row=$body.find('tr[data-form-id="'+r.data.id+'"]');
  if(!$row.length){$row=$('<tr data-form-id="'+r.data.id+'"><td class="uaf-list-name"></td><td><code class="uaf-list-shortcode"></code></td><td><a class="uaf-list-edit"></a></td></tr>');$body.prepend($row);}
  $row.find('.uaf-list-name').text($('#uaf-title').val());$row.find('.uaf-list-shortcode').text(r.data.shortcode);
  $row.find('.uaf-list-edit').attr('href',url.toString()).text(tr('Edit','Редагувати'));
  return r;
 }).catch(e=>{$('#uaf-status').text(e.message||tr('Save failed','Не вдалося зберегти'));throw e;}).always(()=>b.prop('disabled',false));
}
$(document).on('click','#p-image-select',function(e){e.preventDefault();if(!window.wp||!wp.media){alert(tr('WordPress Media Library is unavailable.','Медіатека WordPress недоступна.'));return;}const picker=wp.media({title:tr('Choose an image','Виберіть зображення'),button:{text:tr('Use image','Використати зображення')},library:{type:'image'},multiple:false});picker.on('select',function(){const item=picker.state().get('selection').first().toJSON(),f=fields.find(x=>x.key===selected);if(f){f.image_url=item.url;render();props();}});picker.open();});
$(document).on('click','.uaf-palette-item',function(){addField($(this).data('type'));});
$('#uaf-palette .uaf-palette-item').draggable({helper:'clone',appendTo:'body',zIndex:100000,revert:'invalid'});
$('#uaf-fields').droppable({accept:'.uaf-palette-item',greedy:true,drop:function(e,ui){addField(ui.draggable.data('type'));}});
$(document).on('click','.uaf-palette-help',function(e){e.preventDefault();e.stopPropagation();const tip=$(this).attr('title');if(tip)alert(tip);});
$(document).on('click','.uaf-field-card',function(e){if($(e.target).closest('.uaf-del,.uaf-help,.ui-resizable-handle').length)return;selected=$(this).data('key');render();props();});
$(document).on('click','.uaf-help',function(e){e.stopPropagation();const text=$(this).attr('title');$(this).closest('.uaf-field-card').toggleClass('show-help');let $tip=$(this).siblings('.uaf-inline-help');if(!$tip.length)$tip=$('<span class="uaf-inline-help"></span>').insertAfter(this);$tip.text(text).toggle();});
$(document).on('click','.uaf-del',function(e){e.stopPropagation();const k=$(this).closest('.uaf-field-card').data('key');fields=fields.filter(f=>f.key!==k);if(selected===k)selected=null;render();props();});
$(document).on('click','#uaf-save',function(){saveForm().catch(()=>{});});
$(document).on('click','#uaf-save-template',function(){const title=prompt(tr('Template name:','Назва шаблону:'),$('#uaf-title').val());if(!title)return;$.post(UAFAdmin.ajax,{action:'uaf_template_save',nonce:UAFAdmin.nonce,title,schema:JSON.stringify(fields)}).done(r=>{if(r.success){alert(tr('Template saved.','Шаблон збережено.'));location.reload();}else alert(tr('Could not save template.','Не вдалося зберегти шаблон.'));});});
$(document).on('click','.uaf-template-preview',function(){const schema=$(this).data('schema');if(!Array.isArray(schema))return;if(fields.length&&!confirm(tr('Replace the current fields with this template?','Замінити поточні поля цієї форми вибраним шаблоном?')))return;fields=schema;selected=null;$('#uaf-title').val($(this).data('title')||'');render();props();});
$(document).on('click','#uaf-load-template',function(){const id=$('#uaf-template').val();if(!id)return;$.post(UAFAdmin.ajax,{action:'uaf_template_load',nonce:UAFAdmin.nonce,id}).done(r=>{if(r.success){fields=r.data.schema||[];selected=null;render();props();}else alert(tr('Could not load template.','Не вдалося завантажити шаблон.'));});});
$(document).on('click','#uaf-preview',function(){saveForm().then(r=>{const url=new URL(UAFAdmin.previewUrl||window.location.href);url.searchParams.set('form',r.data.id);url.searchParams.set('uaf_preview','1');window.open(url.toString(),'_blank','noopener');}).catch(()=>{});});
render();
})(jQuery);