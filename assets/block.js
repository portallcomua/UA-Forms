(function(wp){
 'use strict';
 const el=wp.element.createElement;
 const register=wp.blocks.registerBlockType;
 const SelectControl=wp.components.SelectControl;
 const forms=(window.UAFBlock&&UAFBlock.forms)||[];
 const uk=window.UAFBlock&&UAFBlock.language==='uk';
 const t=(en,ua)=>uk?ua:en;
 register('ua-forms/form',{
  title:'UA Form',
  description:t('Display a form created with UA Forms.','Відображення форми, створеної за допомогою UA Forms.'),
  icon:'feedback',
  category:'widgets',
  attributes:{formId:{type:'integer',default:0}},
  edit:function(props){
   const options=[{label:t('Select a form…','Оберіть форму…'),value:0}].concat(forms.map(function(f){return {label:f.label,value:f.value};}));
   return el('div',{className:props.className,style:{padding:'16px',border:'1px dashed #8c8f94'}},
    el('strong',null,'UA Forms'),
    el(SelectControl,{label:t('Choose form','Оберіть форму'),value:props.attributes.formId,options:options,onChange:function(v){props.setAttributes({formId:parseInt(v,10)||0});}}),
    props.attributes.formId?el('p',null,t('Form will be displayed on the published page.','Форма відображатиметься на опублікованій сторінці.')):''
   );
  },
  save:function(){return null;}
 });
})(window.wp);