{block name="title" prepend}{$LNG.lm_recentbattles}{/block}
{block name="content"}
<table class="table569">
<tbody>
<tr>
	<th colspan="2">{$LNG.lm_recentbattles}</th>
</tr>
<tr>
	<td colspan="2">{$LNG.tkb_recent_info}</td>
</tr>
<tr>
	<td>{$LNG.tkb_owners}</td>
	<td>{$LNG.tkb_datum}</td>
</tr>
{foreach $battleList as $row}
<tr>
	<td>
	{if $row.result == "a"}
	<span style="color:#00FF00">{$row.attacker|escape}</span> VS <span style="color:#FF0000">{$row.defender|escape}</span>
	{elseif $row.result == "r"}
	<span style="color:#FF0000">{$row.attacker|escape}</span> VS <span style="color:#00FF00">{$row.defender|escape}</span>
	{else}
	{$row.attacker|escape} VS {$row.defender|escape}
	{/if}
	</td>
	<td>{$row.date}</td>
</tr>
{foreachelse}
<tr>
	<td colspan="2">{$LNG.tkb_recent_none}</td>
</tr>
{/foreach}
<tr>
	<td colspan="2">{$LNG.tkb_legende}<span style="color:#00FF00">{$LNG.tkb_gewinner}</span><span style="color:#FF0000">{$LNG.tkb_verlierer}</span></td>
</tr>
</tbody>
</table>
{/block}
