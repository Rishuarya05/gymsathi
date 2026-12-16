<dialog class="modal" id="void-modal">
  <form method="post" action=""><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Cancel this receipt?</h2><p data-fill="receipt"></p></div></div>
    <div class="modal-body">
      <p class="small muted mb-2">It stays in your records marked <strong>Cancelled</strong>, with your name and the reason. The amount goes back into the member’s dues. The owner is told.</p>
      <div class="field">
        <label class="label" for="void-reason">Why</label>
        <textarea class="textarea" id="void-reason" name="reason" required minlength="3" maxlength="255" placeholder="For example: entered twice by mistake"></textarea>
      </div>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-ghost" data-modal-close>Keep it</button>
      <button type="submit" class="btn btn-danger">Cancel receipt</button>
    </div>
  </form>
</dialog>
