{*
* 2007-2016 PrestaShop
*
* NOTICE OF LICENSE
*
* This source file is subject to the Academic Free License (AFL 3.0)
* that is bundled with this package in the file LICENSE.txt.
* It is also available through the world-wide-web at this URL:
* http://opensource.org/licenses/afl-3.0.php
* If you did not receive a copy of the license and are unable to
* obtain it through the world-wide-web, please send an email
* to license@prestashop.com so we can send you a copy immediately.
*
* DISCLAIMER
*
* Do not edit or add to this file if you wish to upgrade PrestaShop to newer
* versions in the future. If you wish to customize PrestaShop for your
* needs please refer to http://www.prestashop.com for more information.
*
*  @author PrestaShop SA <contact@prestashop.com>
*  @copyright  2007-2016 PrestaShop SA
*  @license    http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
*  International Registered Trademark & Property of PrestaShop SA
*}
{extends file="helpers/options/options.tpl"}

{block name="input"}
	{if $field['type'] == 'pick_list'}
		<div class="col-lg-9">
			<input type="hidden" name="{$key}" id="{$key}" value="{$field['value']|escape:'html':'UTF-8'}" />
			<select id="{$key}_search" class="fixed-width-xxl" data-placeholder="{$field['placeholder']|escape:'html':'UTF-8'}">
				<option value=""></option>
				{foreach $field['list'] as $id => $name}
					<option value="{$id|intval}">{$name|escape:'html':'UTF-8'}</option>
				{/foreach}
			</select>
			<ul id="{$key}_picked" class="list-unstyled fixed-width-xxl" style="margin-top: 5px"></ul>
		</div>
		<script type="text/javascript">
			$(function() {
				var $value = $('#{$key}'), $search = $('#{$key}_search'), $picked = $('#{$key}_picked');

				function show() {
					var ids = $value.val() ? $value.val().split(',') : [];
					$picked.empty();
					$search.find('option').prop('disabled', false);
					$.each(ids, function(i, id) {
						var $option = $search.find('option[value="' + id + '"]').prop('disabled', true);
						$('<li style="margin-bottom: 3px"></li>').append(
							$('<button type="button" class="btn btn-default btn-xs"><i class="icon-remove"></i></button>')
								.attr('title', '{l s='Remove' js=1}')
								.prop('disabled', $value.prop('disabled'))
								.click(function() {
									save($.grep(ids, function(other) { return other !== id; }));
								}),
							document.createTextNode(' ' + ($option.text() || '#' + id))
						).appendTo($picked);
					});
					$search.val('').trigger('chosen:updated');
				}

				function save(ids) {
					$value.val(ids.join(','));
					show();
				}

				$search.chosen({ search_contains: true }).change(function() {
					if (this.value) {
						save(($value.val() ? $value.val().split(',') : []).concat(this.value));
					}
				});

				// the multistore checkbox enables and disables the fields
				new MutationObserver(show).observe($value[0], { attributes: true, attributeFilter: ['disabled'] });
				show();
			});
		</script>
	{else}
		{$smarty.block.parent}
	{/if}
{/block}

{block name="after"}<script type="text/javascript">changeCMSActivationAuthorization();</script>{/block}
