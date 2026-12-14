<div id="modalAckAlert" class="admin-modal">
    <div class="admin-modal-dialog">
        <div class="admin-modal-header">
            <h3>รับทราบเหตุแจ้งเตือน (Commander Acknowledgement)</h3>
            <button class="modal-close-btn" onclick="closeModal('modalAckAlert')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <input type="hidden" id="ackEventId">
            <div class="form-group">
                <label class="form-label" for="ackNotesInput">บันทึกข้อความสั่งการ / รับทราบ:</label>
                <textarea id="ackNotesInput" class="form-control" rows="4" placeholder="เช่น แจ้ง ผบ.หมวด เข้าตรวจสอบแล้ว, สั่งการให้กลับเข้าเขตพื้นที่ฝึกทันที"></textarea>
            </div>
        </div>
        <div class="admin-modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('modalAckAlert')">ยกเลิก</button>
            <button id="btnConfirmAckAlert" class="btn btn-success">ยืนยันการรับทราบ</button>
        </div>
    </div>
</div>
