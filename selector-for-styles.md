# selectors for paragraph, sentence, word styles


TODO create  css styles in specific paragraphedigor.css file 
this file will be extended by the time

p.lead    { font-size: 1.25em; line-height: 1.5; } /* Lead paragraph */
p.note    { border-left: 4px solid #999; padding-left: .75em; } /* Note paragraph */
p.quote   { font-style: italic; margin-inline: 2em; } /* Quote paragraph */
p.caption { font-size: .85em; color: #666; } /* Caption paragraph */

/* orphans and widows without extra markup */
p { orphans: 2; widows: 2; text-wrap: pretty; }

TODO from this paragrapheditor.css file will be generated select box which add to paragraph this style 
example only for explanation:
<select id="para-style">
  <option value="">Normal paragraph</option>
  <option value="lead">Lead paragraph </option>
  <option value="note">Note paragraph</option>
  <option value="quote">Quote paragraph</option>
  <option value="caption">Caption paragraph</option>
</select>

if cursor is not in any text or any text is selected, after selection para-style
will be create paragraph with title
 <p class="lead">Lead paragraph </p>
 


