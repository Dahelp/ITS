'use strict';
const validate = (inputs) => {
 if (!['audit','publish'].includes(inputs.heading_hierarchy_mode)) throw Error('Invalid heading mode');
 for(const [name,value] of Object.entries(inputs)) {
  if (['heading_hierarchy_mode','verify_only'].includes(name)) continue;
  if (![false,'false','none','',null].includes(value)) throw Error('Heading mode conflicts with '+name);
 }
};
if(require.main===module)validate(JSON.parse(process.env.HEADING_INPUTS));
module.exports={validate};
